<?php
if (!defined('ABSPATH')) exit;

add_action('admin_menu', 'vasmon_ale_crear_menu_admin');
function vasmon_ale_crear_menu_admin() {
    add_menu_page(
        'ALE — Automatización Logística Electrónica',
        'ALE 🇨🇴',
        'manage_options',
        'vasmon-ale-settings',
        'vasmon_ale_render_pantalla_ajustes',
        'dashicons-lightning',
        56
    );
}

function vasmon_ale_render_pantalla_ajustes() {
    $diagnostico = '';

    // Consultar y guardar catálogos reales de la cuenta Siigo del usuario
    if (isset($_POST['vasmon_ale_probar_conexion']) && check_admin_referer('vasmon_ale_test_nonce')) {
        $usuario = get_option('vasmon_ale_usuario_api');
        $key     = get_option('vasmon_ale_access_key');
        $token   = vasmon_ale_solicitar_token($usuario, $key);

        if (!$token) {
            $diagnostico = '<div class="notice notice-error"><p><strong>❌ Error de conexión:</strong> Verifica que hayas guardado primero tu Correo de Integración y Access Key correctos.</p></div>';
        } else {
            $headers = array('Authorization' => 'Bearer ' . $token, 'Partner-Id' => 'ALEPlugin');
            
            $docs  = json_decode(wp_remote_retrieve_body(wp_remote_get('https://siigo.com', array('headers' => $headers))), true);
            $taxes = json_decode(wp_remote_retrieve_body(wp_remote_get('https://siigo.com', array('headers' => $headers))), true);
            $pays  = json_decode(wp_remote_retrieve_body(wp_remote_get('https://siigo.com', array('headers' => $headers))), true);

            if (is_array($docs))  update_option('vasmon_ale_cache_docs', $docs);
            if (is_array($taxes)) update_option('vasmon_ale_cache_taxes', $taxes);
            if (is_array($pays))  update_option('vasmon_ale_cache_pays', $pays);

            $diagnostico = '<div class="notice notice-success"><p><strong>✅ ¡Conexión exitosa con Siigo Nube!</strong> Ya cargamos tus opciones abajo. Elige las que correspondan a tu tienda y presiona <strong>Guardar y Activar ALE</strong>.</p></div>';
        }
    }

    $cache_docs  = get_option('vasmon_ale_cache_docs', array());
    $cache_taxes = get_option('vasmon_ale_cache_taxes', array());
    $cache_pays  = get_option('vasmon_ale_cache_pays', array());
    ?>

    <div class="wrap" style="background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); max-width: 850px;">
        <h1 style="color: #1d2327; font-size: 26px; margin-bottom: 4px;">⚡ ALE — Automatización Logística Electrónica</h1>
        <p style="color: #646970; font-size: 14px; margin-top: 0;">Conector gratuito e ilimitado entre WooCommerce y Siigo Nube para Colombia 🇨🇴</p>
        <hr style="border: 0; border-top: 1px solid #dcdcde; margin: 20px 0;">

        <?php echo wp_kses_post($diagnostico); ?>

        <form method="post" action="options.php">
            <?php
            settings_fields('vasmon_ale_grupo_opciones');
            do_settings_sections('vasmon-ale-settings');
            ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row" style="width: 250px; font-weight: 600;">1. Usuario de Integración (Correo)</th>
                    <td><input type="email" name="vasmon_ale_usuario_api" value="<?php echo esc_attr(get_option('vasmon_ale_usuario_api')); ?>" class="regular-text" placeholder="ejemplo@tuempresa.com" required /></td>
                </tr>
                
                <tr valign="top">
                    <th scope="row" style="font-weight: 600;">2. Access Key de Siigo Nube</th>
                    <td>
                        <input type="password" name="vasmon_ale_access_key" value="<?php echo esc_attr(get_option('vasmon_ale_access_key')); ?>" class="regular-text" required />
                        <p class="description">Guarda tus credenciales y usa el botón <strong>Sincronizar Catálogos</strong> de abajo para cargar tus listas automáticamente.</p>
                    </td>
                </tr>

                <tr valign="top">
                    <th scope="row" style="font-weight: 600;">3. Tipo de Documento (Factura)</th>
                    <td>
                        <?php if (!empty($cache_docs) && is_array($cache_docs)) : ?>
                            <select name="vasmon_ale_id_documento" class="regular-text">
                                <option value="">-- Selecciona tu tipo de factura --</option>
                                <?php foreach ($cache_docs as $d) : ?>
                                    <option value="<?php echo esc_attr($d['id']); ?>" <?php selected(get_option('vasmon_ale_id_documento'), $d['id']); ?>>
                                        <?php echo esc_html($d['name'] . ' (ID: ' . $d['id'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else : ?>
                            <input type="number" name="vasmon_ale_id_documento" value="<?php echo esc_attr(get_option('vasmon_ale_id_documento')); ?>" class="small-text" />
                        <?php endif; ?>
                    </td>
                </tr>

                <tr valign="top">
                    <th scope="row" style="font-weight: 600;">4. Impuesto (IVA)</th>
                    <td>
                        <?php if (!empty($cache_taxes) && is_array($cache_taxes)) : ?>
                            <select name="vasmon_ale_id_impuesto" class="regular-text">
                                <option value="">Sin impuesto (No responsable de IVA)</option>
                                <?php foreach ($cache_taxes as $t) : ?>
                                    <option value="<?php echo esc_attr($t['id']); ?>" <?php selected(get_option('vasmon_ale_id_impuesto'), $t['id']); ?>>
                                        <?php echo esc_html($t['name'] . ' - ' . $t['percentage'] . '% (ID: ' . $t['id'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else : ?>
                            <input type="number" name="vasmon_ale_id_impuesto" value="<?php echo esc_attr(get_option('vasmon_ale_id_impuesto')); ?>" class="small-text" />
                            <p class="description">Déjalo vacío si no cobras IVA.</p>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr valign="top">
                    <th scope="row" style="font-weight: 600;">5. Forma de Pago</th>
                    <td>
                        <?php if (!empty($cache_pays) && is_array($cache_pays)) : ?>
                            <select name="vasmon_ale_id_pago" class="regular-text">
                                <option value="">-- Selecciona una forma de pago --</option>
                                <?php foreach ($cache_pays as $p) : ?>
                                    <option value="<?php echo esc_attr($p['id']); ?>" <?php selected(get_option('vasmon_ale_id_pago'), $p['id']); ?>>
                                        <?php echo esc_html($p['name'] . ' (ID: ' . $p['id'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else : ?>
                            <input type="number" name="vasmon_ale_id_pago" value="<?php echo esc_attr(get_option('vasmon_ale_id_pago')); ?>" class="small-text" />
                        <?php endif; ?>
                    </td>
                </tr>
	
		<tr valign="top">
                    <th scope="row" style="font-weight: 600;">4. Impuesto (IVA)</th>
                    <td>
                        <?php if (!empty($cache_taxes) && is_array($cache_taxes)) : ?>
                            <select name="vasmon_ale_id_impuesto" class="regular-text">
                                <option value="">Sin impuesto (No responsable de IVA)</option>
                                <?php foreach ($cache_taxes as $t) : ?>
                                    <option value="<?php echo esc_attr($t['id']); ?>" <?php selected(get_option('vasmon_ale_id_impuesto'), $t['id']); ?>>
                                        <?php echo esc_html($t['name'] . ' - ' . $t['percentage'] . '% (ID: ' . $t['id'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else : ?>
                            <input type="number" name="vasmon_ale_id_impuesto" value="<?php echo esc_attr(get_option('vasmon_ale_id_impuesto')); ?>" class="small-text" />
                            <p class="description">Déjalo vacío si no cobras IVA.</p>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr valign="top">
                    <th scope="row" style="font-weight: 600;">5. Forma de Pago</th>
                    <td>
                        <?php if (!empty($cache_pays) && is_array($cache_pays)) : ?>
                            <select name="vasmon_ale_id_pago" class="regular-text">
                                <option value="">-- Selecciona una forma de pago --</option>
                                <?php foreach ($cache_pays as $p) : ?>
                                    <option value="<?php echo esc_attr($p['id']); ?>" <?php selected(get_option('vasmon_ale_id_pago'), $p['id']); ?>>
                                        <?php echo esc_html($p['name'] . ' (ID: ' . $p['id'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else : ?>
                            <input type="number" name="vasmon_ale_id_pago" value="<?php echo esc_attr(get_option('vasmon_ale_id_pago')); ?>" class="small-text" />
                        <?php endif; ?>
                    </td>
                </tr>

                <tr valign="top">
                    <th scope="row" style="font-weight: 600;">6. Mensaje en la Factura</th>
                    <td>
                        <input type="text" name="vasmon_ale_formato_comentarios" value="<?php echo esc_attr(get_option('vasmon_ale_formato_comentarios', 'Pedido WooCommerce #{id_pedido}')); ?>" class="large-text" style="width: 100%; max-width: 450px;" />
                        <p class="description">Etiquetas disponibles: <strong>{id_pedido}</strong> o <strong>{cedula}</strong>.</p>
                    </td>
                </tr>
            </table>
            <div style="margin-top: 20px;">
                <?php submit_button('Guardar y Activar ALE', 'primary', 'submit', false); ?>
            </div>
        </form>

        <form method="post" style="margin-top: 15px;">
            <?php wp_nonce_field('vasmon_ale_test_nonce'); ?>
            <input type="submit" name="vasmon_ale_probar_conexion" class="button button-secondary" value="🔍 Sincronizar Catálogos de mi Siigo" />
        </form>

        <hr style="border: 0; border-top: 1px solid #dcdcde; margin: 25px 0 12px 0;">
        <p style="color: #8c8f94; font-size: 12px; margin: 0;">Desarrollado con ❤️ por <strong>Vasmon</strong> • Software libre bajo licencia GPLv2 o superior.</p>
    </div>
    <?php
}

add_action('admin_init', 'vasmon_ale_registrar_ajustes');
function vasmon_ale_registrar_ajustes() {
    register_setting('vasmon_ale_grupo_opciones', 'vasmon_ale_usuario_api', 'sanitize_email');
    register_setting('vasmon_ale_grupo_opciones', 'vasmon_ale_access_key', 'sanitize_text_field');
    register_setting('vasmon_ale_grupo_opciones', 'vasmon_ale_id_documento', 'absint');
    register_setting('vasmon_ale_grupo_opciones', 'vasmon_ale_id_impuesto', 'sanitize_text_field');
    register_setting('vasmon_ale_grupo_opciones', 'vasmon_ale_id_pago', 'absint');
    register_setting('vasmon_ale_grupo_opciones', 'vasmon_ale_formato_comentarios', 'sanitize_text_field');
}