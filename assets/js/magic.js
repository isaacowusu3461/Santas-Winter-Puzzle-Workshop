"use strict";

// Manage purchases without allowing client-side balance changes.
document.addEventListener("DOMContentLoaded", function () {

    const button = document.getElementById("purchase-magic");

    const contextElement = document.getElementById(
        "gameplay-context"
    );

    if (!button || !contextElement) {
        return;
    }

    const context = JSON.parse(contextElement.textContent);

    const status = document.getElementById(
        "magic-shop-status"
    );

    const magicBalance = document.getElementById(
        "shop-magic-balance"
    );

    const giftBalance = document.getElementById(
        "shop-gift-balance"
    );

    let pendingId = null;

    let busy = false;

    function createRequestId() {

        if (window.crypto && crypto.randomUUID) {
            return crypto.randomUUID();
        }

        const bytes = new Uint8Array(16);

        crypto.getRandomValues(bytes);

        return Array.from(
            bytes,
            byte => byte.toString(16).padStart(2, "0")
        ).join("");
    }

    button.addEventListener("click", async function () {

        if (busy) {
            return;
        }

        if (!pendingId) {
            pendingId = createRequestId();
        }

        busy = true;

        button.disabled = true;

        status.textContent = "Processing magic purchase...";

        try {

            const response = await fetch("api/magic.php", {

                method: "POST",

                credentials: "same-origin",

                headers: {
                    "Content-Type": "application/json"
                },

                body: JSON.stringify({
                    action: "purchase",
                    request_id: pendingId,
                    csrf_token: context.csrf_token
                })
            });

            const result = await response.json();

            if (!response.ok || !result.success) {

                if (
                    response.status >= 400 &&
                    response.status < 500
                ) {
                    pendingId = null;
                }

                throw new Error(
                    result.message || "Purchase failed."
                );
            }

            magicBalance.textContent =
                result.purchase.magic_balance;

            giftBalance.textContent =
                result.purchase.gifts_balance;

            pendingId = null;

            status.textContent =
                "Purchase confirmed. Refresh to view the updated history.";

        } catch (error) {

            status.textContent =
                error.message +
                (pendingId ? " Retry to confirm the same purchase." : "");

        } finally {

            busy = false;

            button.disabled = false;
        }
    });
});