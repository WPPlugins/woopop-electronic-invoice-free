<?php

use WcElectronInvoice\Admin\Settings\OptionPage;
use function WcElectronInvoice\Functions\filterInput;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

$uidOption  = (int)get_option('pop_account_user_id', false);
$licenseKey = OptionPage::init()->getOptions('license_key') ?: null;
$secretKey  = OptionPage::getK() ?: null;

// Return if POP connected
if ($uidOption && $licenseKey && $secretKey) : ?>
    <style>.wc_el_inv-form.pop_connected {display: none !important;}</style>
    <script id="wizard_not_allowed" type="text/javascript">
        window.location = '<?php echo esc_url_raw(admin_url('admin.php?page=wc_el_inv-options-page&tab=general')); ?>';
    </script>
    <?php return; endif; ?>

<?php
$requiredFields = \WcElectronInvoice\Functions\checkOptions('general');
$tab            = filterInput($_GET, 'tab', FILTER_UNSAFE_RAW) ?: null;
$wizard         = filterInput($_GET, 'wizard', FILTER_UNSAFE_RAW) ?: null; ?>

<!-- #wizard_script -->
<?php
$localized = json_encode(array(
    'ajax_url'         => admin_url('admin-ajax.php'),
    'pop_general_page' => admin_url('/admin.php?page=wc_el_inv-options-page&tab=general'),
    'nonce'            => wp_create_nonce('ajax_wizard_nonce'),
    'mode'             => WC_EL_INV_ENV,
    'default_error'    => esc_html__("Unknown Wizard Error", WC_EL_INV_TEXTDOMAIN),
    'loading_expired'  => esc_html__("Time is up. Try again...", WC_EL_INV_TEXTDOMAIN),
    'loading_setup'    => esc_html__("Setup configuration, please wait...", WC_EL_INV_TEXTDOMAIN),
    'completed'        => esc_html__("Process completed successfully!", WC_EL_INV_TEXTDOMAIN),
    'config_error'     => esc_html__("Error in the setup process, please try again...", WC_EL_INV_TEXTDOMAIN),
    'loading_popup'    => esc_html__("The window could not be opened. Please disable your pop-up blocker and try again.",
        WC_EL_INV_TEXTDOMAIN),
    'window_closed'    => esc_html__("The window was closed without completing the process.", WC_EL_INV_TEXTDOMAIN),
));
echo "<script id='wizard_script_localized' type='text/javascript'>\n/* <![CDATA[ */\n";
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
echo "wizard" . " = {$localized}\n";
echo "/* ]]> */</script>\n";
?>

<style>
  #loading-overlay {
    position:         fixed;
    top:              0;
    left:             0;
    width:            100%;
    height:           100%;
    background-color: rgba(0, 0, 0, 0.6);
    color:            white;
    display:          flex;
    justify-content:  center;
    align-items:      center;
    font-size:        1.5rem;
    z-index:          9999;
  }

  #loading-overlay.hidden {
    display: none !important;
  }

  #loading-overlay.loading::before {
    content:         "";
    display:         block;
    width:           70px;
    height:          70px;
    position:        fixed;
    left:            50%;
    top:             42%;
    margin:          0;
    background:      transparent url("<?php echo  esc_url(WC_EL_INV_URL ."assets/images/loader.png"); ?>") no-repeat center;
    background-size: contain;
    transform:       translate(-50%, -50%);
    border-radius:   100%;
    z-index:         9999;
    animation:       spin 1s linear infinite;
  }
</style>

<?php if ('init' === $wizard && 'wizard' === $tab) : ?>
    <?php if ('prod' === WC_EL_INV_ENV && $requiredFields && $uidOption) : ?>
        <div id="config-end">
            <?php
            echo sprintf('<div style="margin:20px 0;" class="pop-notice notice-info"><p><span class="dashicons dashicons-info"></span> %s</p></div>',
                esc_html__("The data configuration has been completed. You will shortly be redirected to the 'General' section.",
                    WC_EL_INV_TEXTDOMAIN)
            ); ?>
        </div>
        <script id="wizard_end" type="text/javascript">
            setTimeout(() => {
                window.location = '<?php echo esc_url_raw(admin_url('admin.php?page=wc_el_inv-options-page&tab=general')); ?>';
            }, 2500);
        </script>
    <?php else: ?>
        <div id="loading-overlay"><?php echo esc_html__("Loading, please wait...", WC_EL_INV_TEXTDOMAIN) ?></div>
        <script id="wizard_init" type="text/javascript">
            window.wizard = wizard || {};

            /**
             * openNewWindow
             * @param url
             */
            function openNewWindow(url)
            {
                const windowFeatures = "width=900,height=700,top=100,left=100,resizable=yes,scrollbars=yes";
                const popup = window.open(url, "otpWindow", windowFeatures);

                if (!popup) {
                    alert(window.wizard.loading_popup);
                } else {
                    popup.opener = null;
                }

                monitorWindow(popup);
            }

            /**
             * monitorWindow
             * @param popup
             */
            function monitorWindow(popup)
            {
                const checkIntervalMs = 1000; // 1 seconds
                const maxWaitTime = 60000 * 5; // 5 minutes
                let elapsed = 0;

                const checkInterval = setInterval(() => {
                    elapsed += checkIntervalMs;
                    console.log('listening... ', elapsed);

                    if (!popup || popup.closed || elapsed >= maxWaitTime) {
                        const loadingOverlay = document.getElementById("loading-overlay");
                        clearInterval(checkInterval);

                        if (elapsed >= maxWaitTime) {
                            console.log("Timeout: Process took too long.");
                            alert(window.wizard.loading_expired);
                        } else {
                            console.log("The window has been closed.");
                        }

                        loadingOverlay.classList.add("hidden");
                        loadingOverlay.classList.remove("loading");
                        handleWindowClosed();
                    } else {
                        try {
                            const popupUrl = popup.location.href;
                            if (popupUrl.includes("wp-admin/admin.php?page=wc_el_inv-options-page")) {
                                clearInterval(checkInterval);
                                console.log("Redirect detected: ", popupUrl);
                                popup.close();
                                handleProcessCompleted(popupUrl);
                            }
                        } catch (error) {
                            // Ignore CORS error
                        }
                    }
                }, 1000);
            }

            /**
             * handleProcessCompleted
             * @param url
             */
            function handleProcessCompleted(url)
            {
                const loadingOverlay = document.getElementById("loading-overlay");
                const params = new URLSearchParams(new URL(url).search);
                const userId = params.get("user_id");
                const licenseKey = params.get("license_key");
                const status = params.get("status");

                if ('completed' === status && userId) {
                    console.log("Process completed! User ID:", userId, "License Key:", licenseKey);
                    loadingOverlay.innerText = window.wizard.loading_setup
                    loadingOverlay.classList.add("loading");

                    jQuery.ajax({
                        url: window.wizard.ajax_url,
                        method: "POST",
                        data: {
                            action: "wizard_config_get",
                            security: window.wizard.nonce,
                            user_id: userId,
                            license_key: licenseKey.toString()
                        },
                        success: function (response) {
                            console.log('response', response);
                            alert(window.wizard.completed);
                            setTimeout(() => {
                                let url = window.wizard.pop_general_page;
                                url = url.replace(/&#038;/g, "&");
                                console.log('url', url);
                                loadingOverlay.classList.add("hidden");
                                loadingOverlay.classList.remove("loading");
                                window.location = url;
                            }, 100);
                        },
                        error: function (xhr, ajaxOptions, thrownError) {
                            let errorObj = JSON.parse(xhr.responseText);
                            console.log('error')
                            console.log(errorObj);
                            loadingOverlay.classList.add("hidden");
                            loadingOverlay.classList.remove("loading");
                        },
                        complete: function () {
                            console.log('wizard_config_get > complete');
                            loadingOverlay.classList.add("hidden");
                            loadingOverlay.classList.remove("loading");
                        },
                    });

                } else {
                    alert(window.wizard.config_error);
                    console.log(userId, status, licenseKey)
                    loadingOverlay.classList.add("hidden");
                    loadingOverlay.classList.remove("loading");
                }
            }

            /**
             * handleWindowClosed
             */
            function handleWindowClosed()
            {
                alert(window.wizard.window_closed);
                setTimeout(() => {
                    window.location = '<?php echo esc_url_raw(admin_url('admin.php?page=wc_el_inv-options-page&tab=general')); ?>';
                }, 500);
            }

            window.addEventListener("load", function () {
                const loadingOverlay = document.getElementById("loading-overlay");
                setTimeout(() => {
                    if (loadingOverlay) {
                        loadingOverlay.classList.remove("hidden");
                        loadingOverlay.classList.add("loading");
                    }
                    const site = "<?php echo esc_url_raw(site_url('/')); ?>";
                    <?php
                    $domain = esc_url_raw(WC_EL_INV_API_DOMAIN);
                    $pv = esc_attr(WC_EL_INV_VERSION);
                    $uid = esc_attr($uidOption);
                    $code = esc_attr(\WcElectronInvoice\Wizard::randomCode());
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    let url = `<?php echo $domain; ?>/otp-login/?site=${encodeURIComponent(site)}&platform=wordpress&uid=<?php echo $uid; ?>&lang=<?php echo substr(get_locale(), 0, 2); ?>&pv=<?php echo $pv; ?>&v=<?php echo $code; ?>`;
                    url = url.replace(/%3A/g, ":").replace(/%2F/g, "/");
                    openNewWindow(url);
                }, 2000);
            });
        </script>
    <?php endif; ?>
<?php endif; ?>
