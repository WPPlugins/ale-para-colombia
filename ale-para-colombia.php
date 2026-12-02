<?php
/**
 * Plugin Name: ALE para Colombia
 * Description: Conector gratuito, ilimitado y de código abierto para automatizar facturación electrónica entre WooCommerce y Siigo Nube en Colombia.
 * Version: 1.0.0
 * Author: Vasmon
 * Author URI: https://vasmon.studio/
 * License: GPLv2 or later
 * License URI: https://gnu.org
 * Text Domain: ale-para-colombia
 * Requires Plugins: woocommerce
 */

if (!defined('ABSPATH')) exit;

require_once plugin_dir_path(__FILE__) . 'admin-settings.php';

/**
 * 1. INYECTAR CAMPO DE CÉDULA / NIT EN EL CHECKOUT
 */
add_filter('woocommerce_checkout_fields', 'vasmon_ale_agregar_campos_checkout');
function vasmon_ale_agregar_campos_checkout($fields) {
    $fields['billing']['billing_cedula_nit'] = array(
        'label'       => __('Cédula o NIT (Para Facturación Electrónica)', 'ale-para-colombia'),
        'placeholder' => _x('Escribe tu número de documento sin puntos ni guiones', 'placeholder', 'ale-para-colombia'),
        'required'    => true,
        'class'       => array('form-row-wide'),
        'clear'       => true,
        'priority'    => 25
    );

    return $fields;
}

// Guardar datos compatible con HPOS (WooCommerce moderno)
add_action('woocommerce_checkout_create_order', 'vasmon_ale_guardar_campos_meta', 10, 2);
function vasmon_ale_guardar_campos_meta($order, $data) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if (!empty($_POST['billing_cedula_nit'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $order->update_meta_data('_billing_cedula_nit', sanitize_text_field( wp_unslash( $_POST['billing_cedula_nit'])));
    }
}

/**
 * 2. MOTOR DE AUTOMATIZACIÓN ANTE SIIGO NUBE
 */
add_action('woocommerce_order_status_completed', 'vasmon_ale_procesar_factura_automatica', 10, 1);

function vasmon_ale_procesar_factura_automatica($order_id) {
    $order = wc_get_order($order_id);
    if (!$order || $order->get_meta('_vasmon_ale_facturado') === 'yes') return;

    $usuario     = get_option('vasmon_ale_usuario_api');
    $key         = get_option('vasmon_ale_access_key');
    $doc_id      = get_option('vasmon_ale_id_documento');
    $imp_id      = get_option('vasmon_ale_id_impuesto');
    $pago_id     = get_option('vasmon_ale_id_pago');
    $formato_obs = get_option('vasmon_ale_formato_comentarios', 'Pedido WooCommerce #{id_pedido}');

    if (empty($usuario) || empty($key) || empty($doc_id) || empty($pago_id)) {
        $order->add_order_note('ALE: Factura retenida. Completa las credenciales y los IDs en el menú ALE 🇨🇴.');
        return;
    }

    $token = vasmon_ale_solicitar_token($usuario, $key);
    if (!$token) {
        $order->add_order_note('ALE: Error de autenticación con Siigo. Verifica tu Usuario y Access Key.');
        return;
    }

    $cedula_cliente = preg_replace('/[^0-9]/', '', $order->get_meta('_billing_cedula_nit'));
    if (empty($cedula_cliente)) {
        $cedula_cliente = "222222222222"; // Consumidor final DIAN
    }

    $comentarios_procesados = substr(str_replace(
        array('{id_pedido}', '{cedula}'),
        array($order->get_order_number(), $cedula_cliente),
        $formato_obs
    ), 0, 1000);

    $codigos_dane = vasmon_ale_obtener_codigos_dane($order->get_billing_city());

    $body = array(
        "document"     => array("id" => intval($doc_id)),
        "date"         => wp_date('Y-m-d'),
        "observations" => $comentarios_procesados,
        "customer"     => array(
            "identification"  => $cedula_cliente,
            "id_type"         => strlen($cedula_cliente) > 9 ? "31" : "13",
            "name"            => array($order->get_billing_first_name(), $order->get_billing_last_name()),
            "commercial_name" => $order->get_billing_company() ?: ($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
            "address"         => array(
                "address" => $order->get_billing_address_1() ?: 'Dirección no especificada',
                "city"    => array(
                    "country_code" => "Co",
                    "state_code"   => $codigos_dane['state_code'],
                    "city_code"    => $codigos_dane['city_code']
                )
            ),
            "contacts" => array(
                array(
                    "first_name" => $order->get_billing_first_name(),
                    "last_name"  => $order->get_billing_last_name(),
                    "email"      => $order->get_billing_email(),
                    "phone"      => array("number" => preg_replace('/[^0-9]/', '', $order->get_billing_phone()) ?: '3000000000')
                )
            )
        ),
        "items"    => array(),
        "payments" => array(
            array(
                "id"    => intval($pago_id),
                "value" => round(floatval($order->get_total()), 2)
            )
        )
    );

    // Mapear productos
    foreach ($order->get_items() as $item) {
        $product = $item->get_product();
        $qty = max(1, intval($item->get_quantity()));
        $unit_price = round(floatval($item->get_subtotal()) / $qty, 2);

        $item_data = array(
            "code"        => ($product && $product->get_sku()) ? $product->get_sku() : 'PROD-' . $item->get_product_id(),
            "description" => substr($item->get_name(), 0, 200),
            "quantity"    => $qty,
            "price"       => $unit_price
        );

        if (!empty($imp_id) && floatval($item->get_subtotal_tax()) > 0) {
            $item_data["taxes"] = array(array("id" => intval($imp_id)));
        }

        $body['items'][] = $item_data;
    }

    // Incluir envío si tiene costo para que cuadre con el pago total
    $shipping_total = floatval($order->get_shipping_total());
    if ($shipping_total > 0) {
        $shipping_item = array(
            "code"        => "ENVIO-WOO",
            "description" => "Servicio de Envío / Domicilio",
            "quantity"    => 1,
            "price"       => round($shipping_total, 2)
        );
        if (!empty($imp_id) && floatval($order->get_shipping_tax()) > 0) {
            $shipping_item["taxes"] = array(array("id" => intval($imp_id)));
        }
        $body['items'][] = $shipping_item;
    }

    $response = wp_remote_post('https://siigo.com', array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type'  => 'application/json',
            'Partner-Id'    => 'ALEPlugin'
        ),
        'body'    => wp_json_encode($body),
        'timeout' => 45
    ));

    $code = wp_remote_retrieve_response_code($response);

    if (!is_wp_error($response) && ($code === 201 || $code === 200)) {
        $res_data = json_decode(wp_remote_retrieve_body($response), true);
        $num_factura = isset($res_data['name']) ? $res_data['name'] : '';
        $order->update_meta_data('_vasmon_ale_facturado', 'yes');
        $order->add_order_note('🚀 ¡Factura Electrónica ' . $num_factura . ' generada con éxito vía ALE!');
        $order->save();
    } else {
        $msg_error = is_wp_error($response) ? $response->get_error_message() : wp_remote_retrieve_body($response);
        $order->add_order_note('❌ Error API Siigo en ALE (Código ' . $code . '): ' . $msg_error);
        $order->save();
    }
}

function vasmon_ale_solicitar_token($usuario, $key) {
    $response = wp_remote_post('https://siigo.com', array(
        'headers' => array('Content-Type' => 'application/json'),
        'body'    => wp_json_encode(array("username" => $usuario, "access_key" => $key)),
        'timeout' => 15
    ));

    if (is_wp_error($response)) return false;
    $res_body = json_decode(wp_remote_retrieve_body($response), true);
    return isset($res_body['access_token']) ? $res_body['access_token'] : false;
}

/**
 * 3. MAPEO DINÁMICO DE CÓDIGOS DANE
 */
function vasmon_ale_obtener_codigos_dane($ciudad) {
    $ciudad = str_replace(
        array('Á','É','Í','Ó','Ú','Ñ'),
        array('A','E','I','O','U','N'),
        mb_strtoupper(trim($ciudad), 'UTF-8')
    );

    $ciudades_camara = array(
        'BOGOTA'          => array('state_code' => '11', 'city_code' => '11001'),
        'BOGOTA D.C.'     => array('state_code' => '11', 'city_code' => '11001'),
        'SOACHA'          => array('state_code' => '25', 'city_code' => '25754'),
        'CHIA'            => array('state_code' => '25', 'city_code' => '25175'),
        'FACATATIVA'      => array('state_code' => '25', 'city_code' => '25269'),
        'GIRARDOT'        => array('state_code' => '25', 'city_code' => '25307'),
        'TUNJA'           => array('state_code' => '15', 'city_code' => '15001'),
        'DUITAMA'         => array('state_code' => '15', 'city_code' => '15238'),
        'SOGAMOSO'        => array('state_code' => '15', 'city_code' => '15759'),
        'MEDELLIN'        => array('state_code' => '05', 'city_code' => '05001'),
        'ENVIGADO'        => array('state_code' => '05', 'city_code' => '05266'),
        'ITAGUI'          => array('state_code' => '05', 'city_code' => '05360'),
        'BELLO'           => array('state_code' => '05', 'city_code' => '05088'),
        'SABANETA'        => array('state_code' => '05', 'city_code' => '05631'),
        'RIONEGRO'        => array('state_code' => '05', 'city_code' => '05615'),
        'PEREIRA'         => array('state_code' => '66', 'city_code' => '66001'),
        'MANIZALES'       => array('state_code' => '17', 'city_code' => '17001'),
        'ARMENIA'         => array('state_code' => '63', 'city_code' => '63001'),
        'CHINCHINA'       => array('state_code' => '17', 'city_code' => '17174'),
        'CALI'            => array('state_code' => '76', 'city_code' => '76001'),
        'BUENAVENTURA'    => array('state_code' => '76', 'city_code' => '76109'),
        'PALMIRA'         => array('state_code' => '76', 'city_code' => '76520'),
        'TULUA'           => array('state_code' => '76', 'city_code' => '76834'),
        'CARTAGO'         => array('state_code' => '76', 'city_code' => '76147'),
        'PASTO'           => array('state_code' => '52', 'city_code' => '52001'),
        'IPIALES'         => array('state_code' => '52', 'city_code' => '52356'),
	'POPAYAN'         => array('state_code' => '19', 'city_code' => '19001'),
	'BARRANQUILLA'    => array('state_code' => '08', 'city_code' => '08001'),
	'SOLEDAD'         => array('state_code' => '08', 'city_code' => '08758'),
	'CARTAGENA'       => array('state_code' => '13', 'city_code' => '13001'),
	'SANTA MARTA'     => array('state_code' => '47', 'city_code' => '47001'),
	'VALLEDUPAR'      => array('state_code' => '20', 'city_code' => '20001'),
	'MONTERIA'        => array('state_code' => '23', 'city_code' => '23001'),
	'SINCELEJO'       => array('state_code' => '70', 'city_code' => '70001'),
	'RIOHACHA'        => array('state_code' => '44', 'city_code' => '44001'),
	'MAGANGUE'        => array('state_code' => '13', 'city_code' => '13430'),
	'BUCARAMANGA'     => array('state_code' => '68', 'city_code' => '68001'),
	'FLORIDABLANCA'   => array('state_code' => '68', 'city_code' => '68276'),
	'BARRANCABERMEJA' => array('state_code' => '68', 'city_code' => '68081'),
	'CUCUTA'          => array('state_code' => '54', 'city_code' => '54001'),
	'IBAGUE'          => array('state_code' => '73', 'city_code' => '73001'),
	'HONDA'           => array('state_code' => '73', 'city_code' => '73349'),
	'NEIVA'           => array('state_code' => '41', 'city_code' => '41001'),
	'VILLAVICENCIO'   => array('state_code' => '50', 'city_code' => '50001'),
	'YOPAL'           => array('state_code' => '85', 'city_code' => '85001'),
	'FLORENCIA'       => array('state_code' => '18', 'city_code' => '18001'),
	'QUIBDO'          => array('state_code' => '27', 'city_code' => '27001'),
	'SAN ANDRES'      => array('state_code' => '88', 'city_code' => '88001'),
	);

if (array_key_exists($ciudad, $ciudades_camara)) {
return $ciudades_camara[$ciudad];
}

return array('state_code' => '11', 'city_code' => '11001');
}