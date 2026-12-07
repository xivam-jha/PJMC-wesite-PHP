
(function () {
    "use strict";

    // ==========================================
    // PJMC UNIVERSAL SMART BACK ENGINE
    // ==========================================

    if (window.PJMCBackHandler) {
        return;
    }

    const VERSION = "1.0.0";

    const registered = new Map();

    const openingOrder = new WeakMap();

    let previousActive = new Set();

    let sequence = 0;

    let scanScheduled = false;

    let lastCloseTime = 0;

    let observer = null;

    // ==========================================
    // EXISTING DASHBOARD POPUP COMPATIBILITY
    // ==========================================

    const legacyClosers = {
        profilePhotoFullscreen:
            "closeProfilePhotoFullscreen",

        photoEditorModal:
            "cancelPhotoEditor",

        changeConfirmModal:
            "closeChangeConfirmation",

        removeConfirmModal:
            "closeRemoveConfirmation",

        photoModal:
            "closePhotoModal"
    };

    // ==========================================
    // SUPPORTED POPUP SELECTORS
    // ==========================================

    const popupSelector = [

        "dialog[open]",

        ".modal.show",

        ".modal.in",

        ".offcanvas.show",

        ".offcanvas.showing",

        ".swal2-popup",

        "[role='dialog']",

        "[role='alertdialog']",

        "[aria-modal='true']",

        "[data-pjmc-back-popup]",

        "#profilePhotoFullscreen",

        "#photoEditorModal",

        "#changeConfirmModal",

        "#removeConfirmModal",

        "#photoModal"

    ].join(",");

    // ==========================================
    // SAFE SELECTOR MATCH
    // ==========================================

    function matches(element, selector) {

        try {

            return element.matches(selector);

        } catch (error) {

            return false;
        }
    }

    // ==========================================
    // CHECK REAL VISIBILITY
    // ==========================================

    function isVisible(element) {

        if (!element || !element.isConnected) {

            return false;
        }

        if (
            element.closest(
                "[hidden], [aria-hidden='true']"
            )
        ) {

            return false;
        }

        if (
            element.tagName === "DIALOG" &&
            !element.hasAttribute("open")
        ) {

            return false;
        }

        let parent = element;

        while (parent) {

            const style =
                window.getComputedStyle(parent);

            if (
                style.display === "none" ||
                style.visibility === "hidden" ||
                style.visibility === "collapse" ||
                Number(style.opacity) === 0
            ) {

                return false;
            }

            parent = parent.parentElement;
        }

        const rect =
            element.getBoundingClientRect();

        if (
            rect.width <= 0 ||
            rect.height <= 0
        ) {

            return false;
        }

        return (
            rect.bottom > 0 &&
            rect.right > 0 &&
            rect.top < window.innerHeight &&
            rect.left < window.innerWidth
        );
    }

    // ==========================================
    // DETECT POPUP TYPE
    // ==========================================

    function getPopupType(element) {

        if (registered.has(element)) {

            return "registered";
        }

        if (
            Object.prototype.hasOwnProperty.call(
                legacyClosers,
                element.id
            )
        ) {

            return "legacy";
        }

        if (
            element.classList.contains("swal2-popup")
        ) {

            return "sweetalert";
        }

        if (element.tagName === "DIALOG") {

            return "dialog";
        }

        if (
            matches(element, ":popover-open")
        ) {

            return "popover";
        }

        if (
            element.classList.contains("offcanvas")
        ) {

            return "offcanvas";
        }

        if (
            element.classList.contains("modal")
        ) {

            return "modal";
        }

        return "custom";
    }

    // ==========================================
    // CHECK TOP LAYER
    // ==========================================

    function isTopLayer(element) {

        return (
            matches(element, ":modal") ||
            matches(element, ":popover-open")
        );
    }

    // ==========================================
    // Z-INDEX ESTIMATE
    // ==========================================

    function getZIndex(element) {

        let highest = 0;

        let current = element;

        while (current) {

            const value = parseInt(
                getComputedStyle(current).zIndex,
                10
            );

            if (Number.isFinite(value)) {

                highest = Math.max(
                    highest,
                    value
                );
            }

            current = current.parentElement;
        }

        return highest;
    }

    // ==========================================
    // REGISTERED POPUP VISIBILITY
    // ==========================================

    function isRegisteredOpen(element) {

        const config =
            registered.get(element);

        if (!config) {

            return false;
        }

        if (!element.isConnected) {

            registered.delete(element);

            return false;
        }

        if (
            typeof config.isOpen === "function"
        ) {

            return Boolean(
                config.isOpen(element)
            );
        }

        return isVisible(element);
    }

    // ==========================================
    // AUTOMATIC POPUP SCANNER
    // ==========================================

    function scanPopups() {

        const candidates = new Set(
            document.querySelectorAll(
                popupSelector
            )
        );

        // Native HTML popovers.

        try {

            document.querySelectorAll(
                ":popover-open"
            ).forEach(element => {

                candidates.add(element);
            });

        } catch (error) {

            // Older WebView compatibility.
        }

        // Manually registered custom popups.

        registered.forEach(
            (config, element) => {

                candidates.add(element);
            }
        );

        const active = [];

        const currentActive = new Set();

        candidates.forEach(element => {

            const visible =
                registered.has(element)
                    ? isRegisteredOpen(element)
                    : isVisible(element);

            if (!visible) {

                return;
            }

            currentActive.add(element);

            // Track newly opened popup.

            if (
                !previousActive.has(element)
            ) {

                openingOrder.set(
                    element,
                    ++sequence
                );
            }

            active.push(element);
        });

        previousActive = currentActive;

        // ======================================
        // SORT POPUPS BY ESTIMATED LAYER ORDER
        // ======================================

        active.sort((a, b) => {

            // A child popup takes priority
            // over its parent popup.

            if (a.contains(b)) {

                return 1;
            }

            if (b.contains(a)) {

                return -1;
            }

            // Native modal/popover top layer.

            const topDifference =
                Number(isTopLayer(b)) -
                Number(isTopLayer(a));

            if (topDifference !== 0) {

                return topDifference;
            }

            // Higher z-index first.

            const zDifference =
                getZIndex(b) - getZIndex(a);

            if (zDifference !== 0) {

                return zDifference;
            }

            // Most recently opened first.

            return (
                (openingOrder.get(b) || 0) -
                (openingOrder.get(a) || 0)
            );
        });

        return active;
    }

    // ==========================================
    // FIND SAFE CLOSE BUTTON
    // ==========================================

    function findCloseButton(element) {

        const selectors = [

            "[data-pjmc-back-close]",

            "[data-bs-dismiss='modal']",

            "[data-bs-dismiss='offcanvas']",

            "[data-dismiss='modal']",

            "button.btn-close",

            "button[aria-label='Close']",

            "button[aria-label='बंद करें']"

        ].join(",");

        const buttons =
            element.querySelectorAll(
                selectors
            );

        for (const button of buttons) {

            if (
                isVisible(button) &&
                !button.disabled
            ) {

                return button;
            }
        }

        return null;
    }

    // ==========================================
    // CLOSE NATIVE HTML DIALOG
    // ==========================================

    function closeNativeDialog(element) {

        if (
            typeof element.close !== "function"
        ) {

            return "blocked";
        }

        // Respect the page's cancel handler.

        const cancelEvent = new Event(
            "cancel",
            {
                cancelable: true
            }
        );

        const allowed =
            element.dispatchEvent(cancelEvent);

        if (!element.hasAttribute("open")) {

            return "handled";
        }

        if (!allowed) {

            return "blocked";
        }

        element.close();

        return "handled";
    }

    // ==========================================
    // CLOSE BOOTSTRAP COMPONENT
    // ==========================================

    function closeBootstrap(element, type) {

        const bootstrap = window.bootstrap;

        if (bootstrap) {

            const component =
                type === "offcanvas"
                    ? bootstrap.Offcanvas
                    : bootstrap.Modal;

            if (
                component &&
                typeof component.getInstance
                    === "function"
            ) {

                const instance =
                    component.getInstance(
                        element
                    );

                if (
                    instance &&
                    typeof instance.hide
                        === "function"
                ) {

                    instance.hide();

                    return true;
                }
            }
        }

        // Bootstrap 3 / 4 jQuery compatibility.

        if (
            type === "modal" &&
            window.jQuery &&
            window.jQuery.fn &&
            typeof window.jQuery.fn.modal
                === "function"
        ) {

            window.jQuery(element)
                .modal("hide");

            return true;
        }

        return false;
    }

    // ==========================================
    // CLOSE TOPMOST POPUP
    // ==========================================

    function closePopup(element) {

        const type =
            getPopupType(element);

        // --------------------------------------
        // 1. Registered custom popup
        // --------------------------------------

        if (type === "registered") {

            const config =
                registered.get(element);

            const result =
                config.close(element);

            return result === false
                ? "blocked"
                : "handled";
        }

        // --------------------------------------
        // 2. Fees QR panel
        // --------------------------------------

        const qr = element.querySelector(
            ".fd-qr[open]"
        );

        if (
            qr &&
            isVisible(qr) &&
            element.closest("#pj-fees")
        ) {

            qr.open = false;

            return "handled";
        }

        // --------------------------------------
        // 3. Existing dashboard functions
        // --------------------------------------

        if (type === "legacy") {

            const functionName =
                legacyClosers[element.id];

            const closeFunction =
                window[functionName];

            if (
                typeof closeFunction
                    === "function"
            ) {

                closeFunction.call(window);

                return "handled";
            }
        }

        // --------------------------------------
        // 4. SweetAlert2
        // --------------------------------------

        if (
            type === "sweetalert" &&
            window.Swal &&
            typeof window.Swal.close
                === "function"
        ) {

            // Use the real dismissal button
            // if available.

            const cancel = element.querySelector(
                ".swal2-cancel"
            );

            if (
                cancel &&
                isVisible(cancel) &&
                !cancel.disabled
            ) {

                cancel.click();

                return "handled";
            }

            const close = element.querySelector(
                ".swal2-close"
            );

            if (
                close &&
                isVisible(close) &&
                !close.disabled
            ) {

                close.click();

                return "handled";
            }

            // Do not automatically confirm
            // or dismiss mandatory alerts.

            return "blocked";
        }

        // --------------------------------------
        // 5. Existing Fees Diary close button
        // --------------------------------------

        if (
            element.closest("#pj-fees")
        ) {

            const close = element.querySelector(
                "[data-close]"
            );

            if (
                close &&
                isVisible(close) &&
                !close.disabled
            ) {

                close.click();

                return "handled";
            }
        }

        // --------------------------------------
        // 6. Bootstrap modal / offcanvas
        // --------------------------------------

        if (
            type === "modal" ||
            type === "offcanvas"
        ) {

            if (
                closeBootstrap(element, type)
            ) {

                return "handled";
            }
        }

        // --------------------------------------
        // 7. Explicit safe close button
        // --------------------------------------

        const closeButton =
            findCloseButton(element);

        if (closeButton) {

            closeButton.click();

            return "handled";
        }

        // --------------------------------------
        // 8. HTML dialog
        // --------------------------------------

        if (type === "dialog") {

            return closeNativeDialog(
                element
            );
        }

        // --------------------------------------
        // 9. HTML popover
        // --------------------------------------

        if (
            type === "popover" &&
            typeof element.hidePopover
                === "function"
        ) {

            element.hidePopover();

            return "handled";
        }

        // Popup detected but no safe close
        // method available.
        //
        // Do not force CSS display:none.
        // Do not leave the current page.

        return "blocked";
    }

    // ==========================================
    // COLLAPSE KNOWN EXPANDED PANELS
    // ==========================================

    function closeExpandedPanel() {

        const panels = Array.from(
            document.querySelectorAll(
                "#pj-fees .fd-entry[open]," +
                "details[data-pjmc-back-collapse][open]"
            )
        ).filter(isVisible);

        if (panels.length === 0) {

            return false;
        }

        panels[panels.length - 1].open =
            false;

        return true;
    }

    // ==========================================
    // MAIN ANDROID BACK HANDLER
    // ==========================================

    function handleBack() {

        try {

            // Avoid double Back during
            // popup closing animations.

            if (
                Date.now() - lastCloseTime
                    < 400
            ) {

                return "handled";
            }

            // Fresh detection on every Back.

            const popups = scanPopups();

            if (popups.length > 0) {

                const result =
                    closePopup(popups[0]);

                if (result === "handled") {

                    lastCloseTime = Date.now();
                }

                return result;
            }

            // Close expanded transaction
            // details before leaving the page.

            if (closeExpandedPanel()) {

                lastCloseTime = Date.now();

                return "handled";
            }

            // No popup found.
            // Android may navigate back.

            return "none";

        } catch (error) {

            // Fail safely.
            // Never navigate automatically
            // when popup handling has failed.

            return "blocked";
        }
    }

    // ==========================================
    // REGISTER CUSTOM POPUP
    // ==========================================

    function register(
        element,
        closeFunction,
        isOpenFunction
    ) {

        if (
            typeof element === "string"
        ) {

            element =
                document.querySelector(element);
        }

        if (
            !(element instanceof Element) ||
            typeof closeFunction !== "function"
        ) {

            return function () {};
        }

        registered.set(element, {

            close: closeFunction,

            isOpen: isOpenFunction
        });

        scanPopups();

        // Return unregister function.

        return function () {

            registered.delete(element);

            previousActive.delete(element);
        };
    }

    // ==========================================
    // AUTOMATIC DOM CHANGE MONITOR
    // ==========================================

    function scheduleScan() {

        if (scanScheduled) {

            return;
        }

        scanScheduled = true;

        window.requestAnimationFrame(() => {

            scanScheduled = false;

            try {

                scanPopups();

            } catch (error) {

                // Next Back will scan again.
            }
        });
    }

    function startObserver() {

        if (
            observer ||
            !document.documentElement
        ) {

            return;
        }

        observer = new MutationObserver(
            scheduleScan
        );

        observer.observe(
            document.documentElement,
            {
                subtree: true,

                childList: true,

                attributes: true,

                attributeFilter: [
                    "class",
                    "style",
                    "open",
                    "hidden",
                    "role",
                    "aria-hidden",
                    "aria-modal",
                    "data-pjmc-back-popup"
                ]
            }
        );

        scheduleScan();
    }

    // ==========================================
    // PRIVACY SAFE DEBUG SCANNER
    // ==========================================

    function inspect() {

        const popups = scanPopups();

        return {

            version: VERSION,

            count: popups.length,

            types: popups.map(
                getPopupType
            )
        };
    }

    // ==========================================
    // PUBLIC PJMC BACK API
    // ==========================================

    window.PJMCBackHandler = {

        version: VERSION,

        handleBack: handleBack,

        register: register,

        inspect: inspect
    };

    // ==========================================
    // INITIALIZE
    // ==========================================

    if (
        document.readyState === "loading"
    ) {

        document.addEventListener(
            "DOMContentLoaded",
            startObserver,
            {
                once: true
            }
        );

    } else {

        startObserver();
    }

})();
