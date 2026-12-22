=== POP – E-invoicing Suite for WooCommerce: SdI, PEPPOL, KSeF ===
Contributors: popdev, Picaland, mirkolofio, babinimazzari
Tags: e-invoicing, woocommerce, peppol, ksef, sdi
Requires at least: 6.0
Tested up to: 7.2
Stable tag: 7.4.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Turn WooCommerce orders into compliant e-invoices: XML/PDF free, delivery to SdI, PEPPOL, KSeF, ZUGFeRD.

== Description ==
#### Turn your WooCommerce orders into compliant electronic invoices: generate XML and PDF for free, then send them to SdI (Italy), PEPPOL (Belgium and the EU), KSeF (Poland) or ZUGFeRD (Germany).

POP collects the fiscal data at checkout, generates the invoice from each order, handles numbering, VAT treatment and credit notes, and transmits the structured XML to the official network, all from one WordPress workflow, with free and paid plans.

= Get started without an account =
Install the plugin and start generating compliant XML and PDF invoices right away, at no cost, with no account and no setup step required. A free monthly generation allowance is included out of the box.

When you're ready to send documents through a supported network like SdI, PEPPOL or KSeF, or connect a provider such as Fatture in Cloud, Aruba, Zoho or PEC, a short setup wizard built directly into the plugin guides you through connecting your free POP account, right inside your WordPress admin.

Every plan, including Free, can use every supported network and integration. Your plan sets your monthly credit allowance, not which features you can use.

= After you install =
1. Generate XML and PDF invoices from your orders straight away, without an account, within the free monthly allowance.
2. When you want to send to a network, a 4-step wizard connects a free POP account: email, one-time code, company details, pick a channel.
3. Your first invoice reaches SdI (or PEPPOL / KSeF) from the same screen.

= Who POP is built for =
* Italian WooCommerce stores that need every order to become an SdI invoice automatically
* Sole traders and flat-rate ("forfettario") businesses covered by Italy's 2024 e-invoicing obligation
* Stores selling B2B cross-border that need VAT treatment, reverse charge and PEPPOL handled
* Agencies and developers running invoicing for multiple WooCommerce stores

Shop in Belgium? [POP – E-invoicing for Belgium](https://wordpress.org/plugins/pop-e-invoicing-for-belgium/) is a dedicated edition for Belgian Peppol e-invoicing.

= Core features =
* Automatic electronic invoice generation in XML format for completed orders
* Branded PDF invoice generation with custom logo and footer text
* Manual PDF and XML download from the order and document management screens
* Credit note generation in XML and PDF format, where supported by the selected workflow, on any plan including Free
* Fiscal receipt support, where supported by the configured country and integration
* Custom invoice numbering with prefix, suffix, digit length and yearly reset
* Progressive numbering for invoices, credit notes and receipts
* Checkout fields for VAT number, tax ID, destination code, PEPPOL ID and other workflow-specific fiscal data
* VAT number and tax ID validation at checkout, where supported
* Tax regime, VAT treatment, exemption and reverse-charge configuration
* Automatic blocking of zero-total invoices
* Option to exclude zero-value line items from invoices
* Invoice search and filters by date, type, order status, invoice number and order ID
* Automatic PDF invoice email delivery
* HTML invoice display for customer-facing workflows
* HPOS-ready WooCommerce invoice and document management
* No limit on the number of WordPress installations and supported integrations

= Supported transmission networks =
* <a href="https://popapi.io/integration/peppol/">PEPPOL</a> for supported European B2B interoperability workflows, where enabled
* <a href="https://popapi.io/integration/ksef/">KSeF</a> for structured Polish e-invoicing workflows, where enabled
* <a href="https://popapi.io/integration/sdi/">SdI</a> for direct transmission of structured XML invoices, where enabled
* <a href="https://docs.popapi.io/en/guides/integrations/zugferd/">ZUGFeRD / Factur-X</a> for supported German hybrid PDF/XML document workflows, where enabled

POP supports B2B e-invoicing use cases. B2G use cases are not currently supported.

= Integrations =
POP connects WordPress invoicing workflows with supported e-commerce platforms, membership systems, automation tools, national networks and document providers.

* <a href="https://wordpress.org/plugins/woocommerce/">WooCommerce</a> / WooCommerce Subscriptions / WooCommerce HPOS
* <a href="https://paidmembershipspro.com/">Paid Memberships Pro</a> / <a href="https://www.cozmoslabs.com/wordpress-paid-member-subscriptions/">Paid Member Subscriptions by Cozmoslabs</a>
* <a href="https://popapi.io/integration/zoho/">Zoho</a> / <a href="https://popapi.io/integration/aruba-business/">Aruba</a> / <a href="https://popapi.io/integration/fatture-in-cloud/">Fatture in Cloud</a> / <a href="https://popapi.io/integration/pec-interchange-system/">PEC [Interchange System]</a>
* <a href="https://popapi.io/integration/webhook/">Make / Zapier / Webhook automations</a>
* <a href="https://docs.popapi.io/en/guides/integrations/n8n/">n8n</a>
* <a href="https://popapi.io/integrations/">POP API, integrations and direct network connectors</a>

POP supports WooCommerce, WooCommerce Subscriptions, Paid Memberships Pro and other WordPress invoicing workflows. It is also available for Shopify: <a href="https://apps.shopify.com/pop-european-invoicing">https://apps.shopify.com/pop-european-invoicing</a>

= Supported countries and workflows =
POP works at two levels depending on the country, endpoint and configured integration, on any plan including Free.

Full compliance solution:

* Italy and San Marino: structured XML invoice generation, SdI transmission, and electronic signature or compliant archiving where enabled by the selected workflow
* Belgium: structured B2B e-invoicing and PEPPOL transmission (mandatory for domestic B2B between VAT-registered businesses since January 1st, 2026)

Format generation and network submission where your endpoint supports it:

* Germany: ZUGFeRD / Factur-X and PEPPOL documents
* France, Netherlands, United Kingdom: PEPPOL-based workflows
* Poland: KSeF structured XML transmission

Regulatory obligations, timelines and accepted channels vary by jurisdiction, business type and transaction type; users remain responsible for verifying the requirements that apply to their specific case. Coverage is expanding; more markets are on the roadmap.

= For developers =
POP also exposes a REST API, WP-CLI commands (<code>wp popapi invoice search|get|xml|pdf</code>) and an <a href="https://mcp.popapi.io/">MCP endpoint</a> for AI-assisted and scripted invoicing, plus WordPress Abilities for automation-aware workflows. The API powers the plugin itself; most stores never need to touch it.

= Supported document formats =
* Structured XML e-invoices, including UBL where applicable
* PDF invoice copies as human-readable representations
* XML and PDF credit notes, where supported by the selected workflow, on any plan including Free
* Fiscal receipts, where supported by the configured workflow
* ZUGFeRD document bundles for supported German workflows

= API credits and plans =
POP is available in five plans: Free, Basic, Growth, Pro and Enterprise. The Free plan includes 10 API credits per month.

Every plan, including Free, can use every supported network and integration: SdI, PEPPOL, KSeF, ZUGFeRD, Zoho, Aruba, Fatture in Cloud and PEC are all available regardless of plan. Your plan sets your monthly credit allowance and overquota rate, not which features you can use.

A credit is the unit used to measure credit-consuming API operations, such as generating or validating XML, submitting a document to a supported network, applying an electronic signature or activating compliant archiving when enabled. Credit consumption depends on the operation performed, country and workflow.

For paid features, visit: <a href="https://popapi.io/pricing/">https://popapi.io/pricing/</a>.

= Supported payment methods =
* Cash
* Bank Transfer
* Check
* Payment Cards
* SEPA Direct Debit

= Compatibility =
POP is compatible with the latest versions of WordPress and WooCommerce:

* WooCommerce: 9.x.x or higher, with HPOS support
* PHP: 7.4 or higher
* WordPress: 4.6 or higher

For HPOS and optimal performance, we recommend using WordPress 6.x.x and WooCommerce 9.x.x and up.

= Why POP =
E-commerce invoicing is becoming more structured, more local and more connected to national systems. A WooCommerce store may need to collect the right fiscal data at checkout, generate XML invoices, submit documents through SdI, PEPPOL or KSeF, manage credit notes and keep invoice files available for accounting or customer support.

POP was created to make European e-invoicing easier for e-commerce teams: less manual work, fewer disconnected tools and a clearer path from order data to structured invoice documents.

<i>We can’t make compliance sexy, only easier.</i>

= Contributions =
"POP – E-invoicing Suite for WooCommerce" is open source software.
Contribute to its development to continuously improve the plugin!

== Frequently Asked Questions ==

= Do I need to create an account to use POP? =
No. You can install the plugin and start generating XML and PDF invoices right away, with no account and no setup step, within a free monthly generation allowance.

Creating a free POP account is only needed when you want to send documents through a supported network like SdI, PEPPOL or KSeF, or connect a provider such as Fatture in Cloud, Aruba, Zoho or PEC. A short setup wizard built into the plugin guides you through it, right inside your WordPress admin.

= Is the POP plugin free? =
Yes. POP offers a Free plan that includes 10 API credits per month, and every supported network and integration is available on it: the Free plan is not limited to a smaller feature set.

A credit is the unit used to measure credit-consuming API operations. Some plugin features are included without credit consumption, while operations such as XML generation, transmission, electronic signature or archiving may consume credits depending on the configured workflow.

To unlock more credits, you can activate a paid plan.

= Why does POP use API credits instead of “invoices per month”? =
POP is an e-invoicing compliance product. A single invoice may involve multiple compliance actions, such as:

* Generating and validating XML
* Submitting XML to a supported network such as SdI, PEPPOL or KSeF
* Applying an electronic signature, if enabled
* Activating compliant archiving, if enabled

Each credit-consuming operation uses API credits according to your monthly allowance and configured workflow.

= Can I automatically send invoices to supported e-invoicing networks? =
Yes, on any plan including Free. POP can integrate with supported networks such as SdI, PEPPOL and KSeF, automating the transmission of structured XML invoices directly from your e-commerce workflow.

Available networks depend on the country, endpoint and configured integration. Your plan determines your monthly credit allowance, not which networks you can use.

= Is it possible to customize invoices generated with POP? =
Yes. You can customize the PDF invoice template by adding your company logo and custom footer text.
You can also configure invoice prefix, suffix and progressive numbering.

= Does POP support invoicing for foreign customers? =
Yes. POP supports EU and international customers and can route structured XML through supported networks.
Regulatory requirements may vary by jurisdiction, transaction type and business case. Users should verify the specific obligations that apply to them.

= Is it possible to generate credit notes with POP? =
Yes, on any plan including Free. POP supports credit note generation where enabled by the country and workflow.

= What happens if I run out of credits? =
This answer applies to the WordPress open source version of POP.

* Free plan: the service stops when credits are exhausted.
* Paid plans: overquota is allowed. Extra API operations are charged according to your plan’s overquota rate.

You can upgrade your plan at any time to increase your monthly credit quota.
Please note that credit enforcement rules may differ on non-open-source platforms.

= Can I use POP only to generate XML invoices without network submission? =
Yes. POP can be used for XML invoice generation and validation without network submission, and without creating an account, within a free monthly generation allowance.

Network submission, digital signature and compliant archiving are optional capabilities depending on your workflow and country configuration, and are available on every plan including Free.

= Does the plugin offer customer support? =
Yes. For support requests, you can contact us directly through the support link in the plugin or open a ticket from our official website.

= Does the plugin send any data when it's activated? =
No. Activating the plugin sends nothing. What is sent to POP's servers is what the service needs to work (generating and sending documents, and connecting your account), listed in the "External services" section below. Anonymous usage data (your site address and the versions of POP, WordPress, WooCommerce and PHP, the site language and whether it is a multisite) is shared only if you turn on "Share anonymous usage data". It is off by default, you can be asked at the end of the account setup wizard and in the General settings tab, and you can turn it off at any time. No fiscal, personal or business data is part of it.

== External services ==

This plugin is a client for POP (popapi.io), an e-invoicing service run by the same developer. Depending on the features you switch on, it also connects to the services below. It does not contact any other third-party service.

= POP (popapi.io) =
POP is the cloud service that builds the structured XML and PDF documents, sends them over the delivery channels (SdI, PEPPOL, KSeF, ZUGFeRD or Zoho via POP) and holds your account and plan. Generating documents works without an account, within a free monthly allowance; a POP account is needed to send documents and to use a paid plan.

What is sent, and when:

* Each time a document is generated (an invoice, a credit note, a receipt or a PDF, whether you ask for it or it runs automatically when an order reaches the status you chose): the order and fiscal data needed for the document (seller and customer details such as names, addresses, VAT and company numbers and contact details, order lines and amounts).
* When you send a document through a delivery channel, or check its delivery status: the document data or its identifier, with your license key.
* When you connect your account with the setup wizard: the e-mail address you enter, the one-time code, your company and fiscal details, the country and channels you choose, the consents you tick and the name of this plugin, so we know which POP plugin the account was created from.
* When your license or plan is checked or refreshed (after connecting, and when you save the license settings): your site title and address, the plugin and WordPress versions and your license key.
* Only if you turn on "Share anonymous usage data" (off by default): your site address, the versions of POP, WordPress, WooCommerce and PHP, the site language and whether it is a multisite. They are sent once when you turn it on and then about once a week, or when the plugin version changes. Turning it off stops it immediately.
* If you send feedback in the deactivation survey while your account is connected: the reason you choose, your optional message and your site address.
* When you open the plugin's settings page, the plugin retrieves short notices published by POP. This is a read-only request that sends no site data.

Service provided by POP: <a href="https://popapi.io/terms-and-conditions/">Terms and conditions</a>, <a href="https://popapi.io/privacy-policy/">Privacy policy</a>.

= VIES (European Commission) =
When VAT number validation is switched on in the plugin settings (or when you validate a VAT number manually), the plugin asks the European Commission's VIES service whether an EU VAT number is valid. Only the VAT number (country code and number) is sent, at the moment it is checked.

Service provided by the European Commission: <a href="https://ec.europa.eu/taxation_customs/vies/">VIES VAT number validation</a>, <a href="https://commission.europa.eu/legal-notice_en">Legal notice</a>, <a href="https://commission.europa.eu/privacy-policy-websites-managed-european-commission_en">Privacy policy</a>.

= Fatture in Cloud =
Only if you switch on the Fatture in Cloud integration. The plugin sends the invoice, credit note or receipt data of your orders to Fatture in Cloud (api-v2.fattureincloud.it), using the account you authorise, to create the document there and, if you enable that option, to keep stock in sync. It is sent when a document is created or updated and when you connect the account.

Service provided by Fatture in Cloud: <a href="https://www.fattureincloud.it/terms/">Terms</a>, <a href="https://www.fattureincloud.it/privacy/">Privacy policy</a>.

= Aruba Business =
Only if you switch on the Aruba Business integration. The plugin sends the invoice XML to Aruba's e-invoicing web service (ws.fatturazioneelettronica.aruba.it), signing in with your Aruba credentials, so that it is transmitted to SdI, and asks for its delivery status. It is sent when you send an invoice and when its status is checked.

Service provided by Aruba: <a href="https://www.aruba.it/termini-condizioni.aspx">Terms and conditions</a>, <a href="https://www.aruba.it/documents/tc-files/it/11_it_privacy_policy_aruba_spa.aspx">Privacy policy</a>.

= SdI via PEC =
Only if you switch on SdI via PEC. The plugin sends the invoice XML by e-mail, through the SMTP server and the certified mailbox (PEC) you configure, to the SdI address. No POP or other third-party server takes part: the mail provider is your own.

= Slack (optional notifications) =
Only if you enter a Slack token and channel in the settings of the Fatture in Cloud, Aruba or SdI via PEC integrations. The plugin posts short status or error messages about the invoices the integration sends (for example when sending an invoice fails) to Slack (slack.com/api/chat.postMessage).

Service provided by Slack: <a href="https://slack.com/terms-of-service">Terms of service</a>, <a href="https://slack.com/trust/privacy/privacy-policy">Privacy policy</a>.

== Installation ==
This section describes how to install and run the plugin.
1. Upload the 'woopop-electronic-invoice-free' folder to the /wp-content/plugins/ directory.
2. Activate <strong>POP – E-invoicing Suite for WooCommerce</strong> from the WordPress 'Plugins' page.

== Screenshots ==

1. Invoice list - filter and manage every invoice, credit note and receipt by type, status, sent/not-sent, provider and date, with bulk download of XML and CSV.
2. General settings - connect your POP account, switch between Sandbox and Live environment, and manage your company's fiscal data in one place.
3. Integrations - all supported channels in one catalog: SdI, PEPPOL, KSeF, Fatture in Cloud, Aruba and more, activated per site.
4. Integrations (continued) - official SdI, PEPPOL, KSeF and Zoho channels alongside Fatture in Cloud and Aruba Business, each with one-click activation.
5. Connection wizard, step 1 - start with just an email. Documents can already be generated locally without a POP account; connecting is only needed to send them through a delivery channel.
6. Connection wizard, step 2 - verify your email with a one-time code.
7. Connection wizard, step 3 - enter your company details: country, VAT number and contact emails.
8. Connection wizard, step 4 - choose which delivery channel to activate now (e.g. SdI); you can always add more later from Integrations.
9. Connection wizard, step 4 (expanded) - fine-tune the channel with optional digital signature and legal storage, then accept the terms to finish.
10. Connection wizard, done - your POP account is connected and ready to send invoices.
11. Document numbering - configure invoice, receipt and credit note numbering: digit count, yearly reset and suffix format.
12. Advanced settings - set up Reverse Charge with VIES validation and per-case tax treatment codes for EU customers.

== Requirements ==

PHP: >= 7.4
WordPress: >= 4.6

== Changelog ==
= 7.4.0 - 21/12/2026 =
* Fixed: the normative reference for N5 is prefilled with art. 74-ter only for travel agencies (RF11). Other shops start with an empty field; saved texts are kept.
* Fixed: Italian shops now choose, in POP > Documents, the nature and normative reference of the lines without VAT of Italian customers, so exempt sales are no longer sent as N2.2. Confirm your choice after updating: until then, invoices of Italian customers with product lines without VAT are not sent to SdI. Orders that contain gift vouchers are not recognized and have to be handled by hand: the sale of a multi-purpose voucher is not a VAT operation and must not be invoiced.
* Fixed: in the block checkout, a customer who creates an account while ordering now finds the fiscal data (customer type, tax code, VAT number) in the new profile.
* Changed: sending a document to France through POP now shows the result in the order: the document identifier and status are saved instead of a generic "invalid xml" error. E-reporting is not covered yet.

= 7.3.5 - 15/12/2026 =
* Fixed: the block checkout no longer stops with "Fill in all required billing fields" when the customer type or document type is preselected on screen and the customer did not touch it: the value you see is now the value that is sent.
* Fixed: Paid Memberships Pro orders that already have an invoice number no longer take today as their invoice date when they are saved again (for example by a note added by the payment gateway).
* Fixed: the requests the site makes to itself to create XML and PDF files now send your login cookies only to your own site, even when a request is redirected to another address.
* Changed: the database queries for invoice numbering and Paid Memberships Pro orders pass their values in a safer way. Results are unchanged.

= 7.3.4 - 14/12/2026 =
* Fixed: automatic sending works again: since 7.3.3 a document built in the background could be altered, and Fatture in Cloud receipts and invoices failed with "__toString() on null".
* Fixed: the confirmation of "Download XML" no longer says that generating the documents may use credits: generating them is free.
* Fixed: Paid Member Subscriptions invoices and receipts generated after the payment day are now dated on the day the payment was completed, not on the day they are generated.
* Fixed: Paid Member Subscriptions payments report their real completion date instead of today, so invoice and receipt numbers restart on the new year when "Reset the numbers" is ticked.
* Fixed: with "Reset the numbers" never ticked, credit notes with their own numbering no longer restart from 1 on the new year. Counters are reset only with the box ticked.

= 7.3.3 - 09/12/2026 =
* Fixed: in Sandbox the Notifications button no longer asks for the production channel to be registered and no longer shows "Unexpected response from server": it checks the Sandbox account, and when the service refuses the request its own message is shown.
* Fixed: saving an order in the admin no longer ends on a browser XML error page ("lsaquo") when the XML file has to be created during the save.
* Changed: downloading a file from the admin (Save XML, ZUGFeRD) no longer opens a new tab: a loading indicator is shown and, if the download fails, the reason appears in a dialog on the same screen.
* Fixed: a WooCommerce refund with no products, shipping or fees no longer produces an invalid credit note: POP now explains that the note has to be issued outside the plugin. Credit notes already sent are unchanged.
* Fixed: with "Generate proforma in HTML" on, the proforma page is now filtered before it is shown: only the layout, text and images of the document are kept, nothing that could run in the browser. It looks the same as before.
* Fixed: shops in an EU country without a state or province (for example France or Germany) no longer write a PHP warning in the log each time a document is created.
* Changed: "Download XML" in the Invoices list now asks for a confirmation first, showing how many documents and which filters are included, because documents without a saved XML file are generated and may use credits.
* Fixed: at the end of the setup wizard, POP now saves the account details and the connection only when they belong to the account whose email you verified with the code; otherwise nothing is saved and you are asked, in your language, to verify your email again, with a button to reload the page and an automatic reload after 10 seconds.

= 7.3.2 - 02/12/2026 =
* Changed: the plugin is now called "POP – E-invoicing Suite for WooCommerce: SdI, PEPPOL, KSeF" in the Plugins list and on WordPress.org, to show that one plugin covers every supported e-invoicing network. The plugin slug, your settings and your data are unchanged.
* Changed: tested with WordPress 7.2 and PHP 8.6.
* Fixed: with Invoices in Cloud and "Add virtual stamp duty" on, the 2 euro virtual stamp duty is no longer added to every order above 77.47 euro: it is added only when the document needs it, the same as the electronic invoice sent to SdI.
* Fixed: with Invoices in Cloud, the twice daily job no longer stops at the first order that Invoices in Cloud refuses: the other orders get their document in the same run, and the connection is renewed a few minutes before it expires.
* Fixed: Invoices in Cloud receipts: the corrispettivo now carries the same totals as its receipt (no longer zero), with lines that add up to them, it is always linked to its own order, and one that fails after its receipt is tried again automatically twice a day without creating duplicates, with an email that names the corrispettivo instead of the invoice.
* Changed: invoices and credit notes dated from 1 January 2027 now cite the new Italian VAT consolidated act (D.Lgs. 10/2026) in the normative references POP writes for you, for example "Esente art. 37 D.Lgs. 10/2026" instead of "Esente art. 10 DPR 633/72". Documents dated up to 31 December 2026 keep the previous references, and the settings now point out the references you typed yourself that still cite DPR 633/72, so you can update them.
* Fixed: the ZIP of the XML files and the documents the plugin reads by itself (e-mail attachment, membership plugins, background tasks) now use the XML file already saved for each document instead of creating it again, so a document already sent keeps the file that was sent.
* Fixed: with automatic XML saving, simultaneous downloads or bulk actions, two orders could get the same XML file name, and downloading the XML of one invoice could give the file of another. Each document now gets its own file name and its own saved file.
* Fixed: the "POP Checkout Fields" block shows the tax fields again in the editor of the checkout page on WordPress 7.1 and later, and now uses the current WordPress block and React interfaces, so the block checkout keeps working with the next versions.
* Fixed: in the block checkout the tax fields now always follow the shop rules from the first page load, for example the customer type and the tax code stay hidden for a customer outside the EU when the shop does not ask for them there.
* Fixed: with debug mode on, WordPress no longer warns that the plugin translations are loaded too early, and the tabs of the settings page now always follow the language of the logged in user, also when it differs from the site language.
* Fixed: the Zoho connection check no longer puts your POP license key in the web address of the request, so the key no longer shows up in server and proxy access logs; it is now sent only inside the request.
* Fixed: the library the plugin uses to talk to Invoices in Cloud and Aruba is updated to a version with no known security issues.
* Changed: the setup wizard now explains that, without a POP account, the POP service already builds your documents from the order data, and that the account is only needed to send them through a delivery channel.

= 7.3.1 - 13/11/2026 =
* Fixed: the XML orders list no longer crashes with Invoices in Cloud active when a membership refund (credit note) is listed.
* Fixed: with "Generate proforma in HTML" on, the invoice link of the customer now shows the proforma page in the browser instead of downloading a file that cannot be opened.
* Changed: the settings tabs, the setup wizard and the invoice list filters now open only from the plugin's own menus and links (an address typed by hand opens General and shows the unfiltered list), and every form and link the plugin handles is checked once more for security.
* Fixed: the settings you save or import are now cleaned in depth: text nested inside a setting is cleaned too, not only the first level.
* Fixed: the link that opens the PDF of an invoice is now valid only for one document of one source (shop orders or memberships), so a link for a shop order can no longer open a membership order that has the same number. The link must also name its source, and a link sent before this update asks to be requested again.
* Fixed: the setup wizard and "Refresh license info" now save only the settings they are meant to set, and only when the values are valid; anything else sent back by the POP account is ignored. The General settings tab and the settings import write only the plugin's own known options.
* Fixed: the document number in the WooCommerce orders page shows the Invoices in Cloud icon and sync button again instead of raw HTML, for invoices and credit notes.

= 7.3.0 - 29/10/2026 =
* Added: invoices and credit notes for an intra-EU supply of goods (exemption code VATEX-EU-IC) now carry the country the goods are delivered to: the shipping country of the order, or the billing country when the checkout asks for a single address.
* Changed: the tax exemption code fields in the settings and on the order now explain that they expect an official VATEX code (for example VATEX-EU-IC or VATEX-EU-AE), only for zero-rate sales.
* Fixed: a tax exemption code saved for a customer whose order has VAT on every line is no longer sent with the document, so the document is not refused.
* Fixed: the customer's post code is now sent as it is on the order in a PEPPOL document also on the PEPPOL sandbox, where a customer abroad used to get the placeholder 00000 that only SdI needs.

= 7.2.3 - 21/10/2026 =
* Fixed: security: the block checkout now stores only the plugin's own invoice fields on the order and on the customer profile, and the tax details on the order confirmation page are shown only to the customer who can see that order.

= 7.2.2 - 21/10/2026 =
* Fixed: an invoice not yet sent now follows a refund of its items: the product and fee lines go down by what was refunded, so the lines and the total match. An invoice already sent or marked as sent no longer changes when the order is refunded, wherever it is generated again (for example the PDF in My account).
* Fixed: a document not sent yet is built again from the current order data every time you save the order, and a document already sent keeps its files. After Undo the document is built again with the current settings, so a corrected invoice or credit note can be sent again.
* Fixed: the invoice, receipt and credit note links that customers see in My account no longer include the site secret key in the address.
* Fixed: when the invoice or receipt PDF cannot be generated, the download now shows an error instead of a file that cannot be opened.
* Fixed: in the block checkout, the order summary and the order screen no longer show a tax code, VAT number or SdI code that was removed from the order (for example after choosing a receipt).
* Fixed: in Peppol and KSeF shops, the Paid Memberships Pro and Paid Member Subscriptions checkouts now report a tax code that is too short outside Italy while the customer types, as the other checkouts do.
* Fixed: a customer's saved VAT number and SdI code now come only from company and freelance customers who see those fields, in the classic, block and Paid Memberships Pro checkouts, so a private customer or a receipt no longer fills them in or empties them for the next checkout.
* Fixed: in Paid Memberships Pro checkouts, a tax code that the customer clears is now saved as empty, so the old code no longer comes back in the next checkout or ends up on the invoice of a freelance customer.
* Fixed: in Paid Memberships Pro, a receipt no longer saves placeholder VAT, recipient code and tax code values on the order, the invoice data or the customer profile.
* Fixed: in Paid Memberships Pro, the tax code of a freelance customer no longer comes from an old customer profile on invoices and renewals, and Peppol and KSeF shops no longer keep a tax code for freelance and company customers.
* Fixed: the credit usage text in the SdI settings no longer mentions a credit for generating the XML or a minimum of 2 credits per invoice, since only the sending costs a credit.
* Fixed: each credit note of an order now keeps its own SdI data and files: a second credit note no longer replaces the first, a credit note already sent cannot be sent twice, and Undo clears only that credit note.
* Fixed: the credit usage texts in the PEPPOL settings no longer mention a credit for generating the document or a minimum of 2 credits, and the ZUGFeRD note now says 1 credit per bundle instead of 2.
* Fixed: the credit usage text in the KSeF settings no longer mentions a credit for generating the document or a minimum of 2 credits.

= 7.2.1 - 13/10/2026 =
* Added: in the checkout settings, Peppol and KSeF shops can now choose how the tax code of a private customer works (not shown, optional, required everywhere, in the EU or in Italy only), without writing code.
* Fixed: in Peppol and KSeF shops, the tax code in the classic and block checkouts now follows the country the customer picks (required mark, optional text or hidden) without reloading the page, and a required code left empty is reported once.
* Fixed: a shop that makes the tax code mandatory no longer blocks customers outside the EU when the checkout does not show them the field (classic, block, Paid Memberships Pro and Paid Member Subscriptions checkouts).
* Fixed: in Peppol and KSeF shops, a tax code of a customer outside Italy needs at least 6 letters or digits when it is filled in, required or optional (a shorter optional code used to be accepted).
* Fixed: in the Paid Memberships Pro and Paid Member Subscriptions checkouts, a filled tax code that is too short, or an Italian one in the wrong format, is now refused, with every payment gateway.
* Fixed: a customer's saved tax code is no longer cleared by an order that does not use it (a company, a receipt, a country where the field is not shown), and the checkout fills in a company's tax code with its VAT number.
* Improved: in the block checkout, the invoice fields now look like the native WooCommerce fields (no asterisk, a small red message under the field instead of a large notice), in every shop with the block checkout, SdI shops included.
* Fixed: in the block checkout, the VIES check of the VAT number and the Italian tax code check (when enabled) now work from the first moment, not only after the customer changes the customer type.
* Fixed: the Paid Member Subscriptions checkout now recognizes the customer type and the document choice it receives, so the fiscal fields required for a company or freelance customer are checked too, and changing the document choice no longer stops the billing fields from updating.
* Fixed: the Import options box on the settings page is now always empty and no longer re-applies an old import every time you save.

= 7.2.0 - 09/10/2026 =
* Fixed: orders paid at checkout with Stripe or PayPal are now picked up for automatic invoicing in Fatture in Cloud, instead of depending on which request completed the payment.
* Improved: the Fatture in Cloud log now says why an order was skipped by the automatic import and why a scheduled import failed, so a missing invoice is easier to trace.
* Improved: when an invoice is rejected as invalid, you now see which field to fix, with the value sent, the reason and a suggestion, instead of a generic message.
* Improved: the Paid Memberships Pro checkout no longer mentions the plugin name in the text that explains why the invoice fields are collected.
* Fixed: the XML documents list no longer stops with an error when you filter by only a start date or only an end date on sites that use Cozmos or Paid Memberships Pro; an empty date is now ignored instead of filtering on 1 January 1970.
* Fixed: the invoice PDF is now attached to the completed-order email also when the order is completed automatically (payment gateway, scheduled task) and not by an administrator; when the PDF cannot be created the email is sent without it, instead of carrying an error page as attachment.
* Fixed: in the XML documents list, the date filter now also applies to Paid Memberships Pro and Paid Member Subscriptions orders when you filter completed orders; before, they showed up even with dates outside the range.
* Fixed: the nature code of an operation without VAT is now sent to the SdI without the number that the selector adds to it (for example N3.1 instead of N3.1_1), also for shops outside Italy and for orders already created, so these documents are no longer rejected.
* Fixed: the per-product reverse charge setting and the free gift product setting work again at checkout and in the invoice: products excluded or included one by one are now taken into account when the VAT is calculated.
* Fixed: data read from checkout forms, admin pages and download links is now cleaned before it is used. Custom code hooked on the default customer type and the reverse-charge save filters now receives only the invoice checkout fields (cleaned) instead of the whole submitted form.
* Fixed: saving a WooCommerce order or a Cozmos payment in the admin no longer deletes the already-generated invoice/credit-note files unless the data they are built from actually changed.
* Fixed: the links that download or view an invoice XML or PDF, or export the orders CSV, from the admin now carry a security check that expires with the page. A link saved in the browser or copied from an older page asks you to reload the page instead of downloading.
* Fixed: invoice fields sent with a WooCommerce, Paid Memberships Pro or Paid Member Subscriptions form are now stored only when the form comes from your own pages, so a checkout page kept in a long-lived cache has to be refreshed to keep saving them.
* Fixed: the CSV export of orders that have no phone number, company or address no longer writes warnings to the debug log; the missing details are simply left blank.
* Fixed: marking orders as completed in bulk now skips the invoice PDF email attachment from either bulk menu of the orders list, as intended; before, only the top menu did.
* Fixed: your license key and integration settings are no longer written to the server's PHP error log when you connect your account or refresh the license info.
* Fixed: saving a document no longer interferes with other plugins that watch file deletion, such as CDN or media offload plugins, and files can be deleted normally afterwards.
* Fixed: the POP entry in the admin bar is now shown only to users who can manage the plugin, instead of to every logged-in user.
* Fixed: the notice shown when no supported provider is active now names the plugin correctly and tells you to activate WooCommerce or a supported membership plugin.
* Fixed: the settings page now carries the name of the plugin in the browser tab, instead of a fixed "Electronic Invoice - Settings" text.
* Fixed: the next invoice number shown in the settings is now always up to date after an invoice is generated, also on sites that use an object cache such as Redis; before, an old number could be shown and saved back.
* Fixed: the XML documents list no longer stops with an error when you search for the number of a credit note, or when the address contains a date filter that is not a valid date; the credit note is found, and an invalid date is ignored.
* Added: in shops outside Italy, private customers can now enter their tax code at checkout (optional) and it is printed on the PDF; the XML documents stay the same. Shop owners can make the field required or hide it with a filter.

= 7.1.1 - 29/09/2026 =
* Fixed: the "Contact us" link on the settings page is now shown as the intended green button in the corner of the screen; a missing closing bracket in the admin stylesheet had silently dropped that style (and the "share anonymous usage data" notice spacing next to it) since it was introduced.
* Removed: the third-party chat widget on the settings page is gone; "Contact us" is now a simple, styled link to the support ticket page on every package, with nothing loaded from outside WordPress.org.

For the full version history, see <a href="https://pub.popapi.io/wordpress/changelog.txt">the complete changelog</a>.
