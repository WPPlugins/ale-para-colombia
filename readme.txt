=== ALE para Colombia ===
Contributors: vasmon
Tags: woocommerce, siigo, colombia, dian, electronic invoicing
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free, unlimited, and open-source connector to automate electronic invoicing between WooCommerce and Siigo Nube in Colombia.

== Description ==

**ALE (Automatización Logística Electrónica)** is a 100% free, unlimited, and open-source connector developed by **Vasmon** to integrate your **WooCommerce** store with **Siigo Nube** in Colombia.

Forget about expensive monthly subscriptions, order limits, or sales commissions. Install ALE directly on your own WordPress site and automate your DIAN electronic invoicing in minutes.

= Key Features =

* **100% Free and Unlimited:** No invoice limits, subscriptions, or hidden fees. Runs directly on your own server.
* **Automatic Invoicing:** Issues the electronic invoice in Siigo Nube the instant a WooCommerce order status changes to **Completed**.
* **Native Cédula / NIT Field:** Automatically adds the tax ID field to the WooCommerce checkout (with automatic fallback to *Consumidor Final 222222222222* when applicable).
* **1-Click Catalog Synchronization:** Uses GET requests to the Siigo API to fetch your document types, taxes (VAT/IVA), and payment methods into dropdown menus so you can configure everything without touching code.
* **Automatic DANE Codes:** Maps major Colombian cities to their official DANE codes to prevent invoice rejections.
* **HPOS Compatible:** Fully adapted to High-Performance Order Storage in modern WooCommerce versions.

Legal Notice: This software is provided "as is", without warranty of any kind. The user is responsible for verifying the proper tax and accounting configuration of their invoices with Siigo and DIAN.

== External services ==

This plugin connects to the **Siigo Nube API** (https://api.siigo.com) to authenticate your account, retrieve your accounting catalogs, and issue electronic invoices in Colombia.

* **What data is sent and when:**
  * **Authentication & Catalog Sync:** When you save your credentials and click the "Sync My Siigo Catalogs" button in the admin settings, the plugin sends your Siigo API username (email) and access key to obtain an authorization token and fetch your document types, taxes, and payment methods.
  * **Invoice Generation:** Whenever a WooCommerce order reaches the **Completed** status, the plugin sends the customer's billing details (name, Cédula/NIT ID, email, phone, address, city) and purchased items/totals to Siigo to generate the electronic invoice.
* **Service provider:** This service is provided by **SIIGO S.A.S.** Please review their [Terms and Conditions](https://seguridad.siigo.com/paises/colombia/legal/terminos) and [Privacy Policy](https://seguridad.siigo.com/paises/colombia/seguridad/politica-de-seguridad) before connecting your store.

== Installation ==

= Step 1: Install in WordPress =
1. Download the plugin or search for it under **Plugins > Add New** in your WordPress dashboard.
2. Click **Install Now** and then **Activate Plugin**.

= Step 2: Get Your Siigo Nube Credentials =
1. Log in to your **Siigo Nube** account.
2. Click the **Settings (gear)** icon in the top-right corner.
3. Go to **More Settings > Integrations > API User Credentials** (*Más configuraciones > Integraciones > Credenciales de usuario API*).
4. Copy your **API User (email)** and your **Access Key**.

= Step 3: Configure ALE in WordPress =
1. In the WordPress sidebar menu, go to **ALE**.
2. Paste your **Integration User (Email)** and **Access Key**, then click **Save and Activate ALE**.
3. Click the **Sync My Siigo Catalogs** button.
4. Select your **Document Type (FV)**, **Tax (IVA)**, and **Payment Method** from the dropdown menus.
5. Click **Save and Activate ALE** again, and you are ready to go!

== Frequently Asked Questions ==

= Are there any invoice limits or hidden fees? =
None. ALE is free, open-source software developed by Vasmon to empower e-commerce in Colombia. It has no order caps and charges zero commissions per sale.

= Where do I find the credentials gear icon in Siigo Nube? =
Inside your Siigo Nube dashboard, look at the top-right bar next to your profile, click the **Settings gear > More Settings > Integrations > API User Credentials**.

= What happens if my products have a shipping cost? =
ALE automatically includes the shipping cost as an additional line item on the invoice so the total matches the exact payment received in WooCommerce.

== Changelog ==

= 1.0.0 =
* Initial official release: automatic electronic invoicing, checkout Cédula/NIT field, catalog sync via GET API, DANE code mapping, and HPOS support.