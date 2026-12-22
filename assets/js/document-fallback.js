/**
 * Stand-alone fallback pages (overquota / document error): "Close tab" button.
 * Loaded through wp_print_scripts() in src/Functions/CloudApi.php.
 */
(function () {
    var closeButton = document.getElementById("pop-close-tab");
    var closeHelp = document.getElementById("pop-close-help");
    if (!closeButton) {
        return;
    }
    closeButton.addEventListener("click", function () {
        window.close();
        window.setTimeout(function () {
            if (closeHelp) {
                closeHelp.style.display = "block";
            }
        }, 300);
    });
})();
