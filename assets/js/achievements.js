"use strict";

// Display server-owned achievement information.
document.addEventListener("DOMContentLoaded", function () {

    const contextElement = document.getElementById(
        "gameplay-context"
    );

    if (!contextElement) {
        return;
    }

    const context = JSON.parse(
        contextElement.textContent
    );

    const authenticated =
        context.authenticated === true;

    const notification = document.getElementById(
        "achievement-notification"
    );

    const shareInput = document.getElementById(
        "achievement-share-link"
    );

    const copyButton = document.getElementById(
        "copy-achievement-link"
    );

    const shareStatus = document.getElementById(
        "achievement-share-status"
    );

    const displayedSessions = new Set();

    let requestNumber = 0;

    let currentLevel = null;

    // Update a reward counter if it exists on the page.
    function setCounter(id, value) {

        const element = document.getElementById(id);

        if (element) {
            element.textContent = value;
        }
    }

    // Retrieve current account balances from the server.
    async function refreshRewards() {

        if (!authenticated || !notification) {
            return null;
        }

        const requestId = ++requestNumber;

        try {

            const response = await fetch(
                "api/achievements.php?action=summary",
                {
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );

            const result = await response.json();

            if (!response.ok || !result.success) {

                throw new Error(
                    "Reward information is unavailable."
                );
            }

            // Prevent an older response from replacing newer data.
            if (requestId !== requestNumber) {
                return null;
            }

            const summary = result.summary;

            setCounter(
                "gifts-balance",
                summary.gifts_balance
            );

            setCounter(
                "magic-balance",
                summary.magic_balance
            );

            setCounter(
                "available-magic",
                summary.magic_balance
            );

            setCounter(
                "achievement-count",
                summary.achievement_count
            );

            setCounter(
                "player-level",
                summary.player_level
            );

            setCounter(
                "experience-points",
                summary.experience_points
            );

            currentLevel = summary.player_level;

            setCounter(
                "reward-connection-status",
                "Account rewards synchronized."
            );

            return summary;

        } catch (error) {

            if (requestId === requestNumber) {

                setCounter(
                    "reward-connection-status",
                    "Rewards could not be refreshed. Reload to try again."
                );
            }

            return null;
        }
    }

    // Display the rewards recorded for a completed puzzle.
    function displayRewards(state) {

        if (
            !authenticated ||
            !notification ||
            !state ||
            state.status !== "completed" ||
            !state.rewards ||
            displayedSessions.has(state.id)
        ) {
            return;
        }

        const rewards = state.rewards;

        if (
            !Array.isArray(rewards.achievements) ||
            rewards.achievements.length === 0
        ) {
            return;
        }

        displayedSessions.add(state.id);

        notification.replaceChildren();

        const heading = document.createElement("h3");

        heading.textContent = "Achievements Unlocked!";

        notification.appendChild(heading);

        const list = document.createElement("ul");

        rewards.achievements.forEach(function (achievement) {

            const item = document.createElement("li");

            item.textContent =
                `${achievement.title}: ` +
                `+${achievement.gift_reward} gifts, ` +
                `+${achievement.xp_reward} XP`;

            list.appendChild(item);
        });

        notification.appendChild(list);

        const totals = document.createElement("p");

        totals.textContent =
            `Total rewards: +${rewards.gifts_earned} gifts ` +
            `and +${rewards.experience_earned} XP.`;

        notification.appendChild(totals);

        const link = document.createElement("a");

        link.href = "achievements.php";

        link.textContent = "View your achievements";

        notification.appendChild(link);
    }

    // Receive authoritative gameplay updates.
    document.addEventListener(
        "workshop:game-state",
        async function (event) {

            const state = event.detail;

            if (!state || !authenticated) {
                return;
            }

            if (state.status === "playing") {

                if (notification) {
                    notification.replaceChildren();
                }

                return;
            }

            if (state.status !== "completed") {
                return;
            }

            const previousLevel = currentLevel;

            displayRewards(state);

            const summary = await refreshRewards();

            if (
                summary &&
                previousLevel !== null &&
                summary.player_level > previousLevel &&
                notification &&
                notification.childElementCount > 0
            ) {

                const levelMessage =
                    document.createElement("p");

                levelMessage.textContent =
                    `Level up! You reached level ` +
                    `${summary.player_level}.`;

                notification.appendChild(levelMessage);
            }
        }
    );

    // Convert the relative showcase link into a shareable URL.
    if (shareInput) {

        shareInput.value = new URL(
            shareInput.value,
            window.location.href
        ).href;
    }

    // Copy the player's achievement showcase link.
    if (copyButton && shareInput && shareStatus) {

        copyButton.addEventListener(
            "click",
            async function () {

                try {

                    if (
                        !navigator.clipboard ||
                        !window.isSecureContext
                    ) {

                        throw new Error(
                            "Clipboard access unavailable."
                        );
                    }

                    await navigator.clipboard.writeText(
                        shareInput.value
                    );

                    shareStatus.textContent =
                        "Achievement showcase link copied.";

                } catch (error) {

                    shareInput.focus();

                    shareInput.select();

                    shareStatus.textContent =
                        "Select and copy the highlighted link manually.";
                }
            }
        );
    }

    // Load existing account rewards when opening the home page.
    refreshRewards();

    // Refresh balances when returning to the browser tab.
    document.addEventListener(
        "visibilitychange",
        function () {

            if (!document.hidden) {
                refreshRewards();
            }
        }
    );
});