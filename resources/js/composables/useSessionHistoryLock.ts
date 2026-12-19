import { onMounted, onUnmounted } from "vue";

let isLoggingOut = false;

export const markSessionLoggingOut = (): void => {
    isLoggingOut = true;
};

export function useSessionHistoryLock(): void {
    const pushBoundaryGuard = (): void => {
        if (isLoggingOut) {
            return;
        }
        const currentUrl = window.location.href;
        const state = window.history.state ?? {};

        if (!state.__hrms_guard) {
            window.history.replaceState(
                { ...state, __hrms_boundary: true },
                "",
                currentUrl,
            );
            window.history.pushState(
                { ...state, __hrms_guard: true },
                "",
                currentUrl,
            );
        }
    };

    const onPopState = (event: PopStateEvent): void => {
        if (isLoggingOut) {
            return;
        }

        const state = event.state;

        if (!state || state.__hrms_boundary || (!state.page && !state.__hrms_guard)) {
            window.history.pushState(
                { ...(state ?? {}), __hrms_guard: true },
                "",
                window.location.href,
            );
        }
    };

    onMounted(() => {
        isLoggingOut = false;
        pushBoundaryGuard();
        window.addEventListener("popstate", onPopState);
    });

    onUnmounted(() => {
        window.removeEventListener("popstate", onPopState);
    });
}
