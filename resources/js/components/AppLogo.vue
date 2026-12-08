<template>
    <!-- Wrapped: the sidebar button shrinks direct svg children to size-4. -->
    <div
        class="size-10 shrink-0 group-data-[collapsible=icon]:size-8 dark:brightness-150"
    >
        <!-- The square viewBox frames the mark above the wordmark in the shared logo (as on the login page). -->
        <svg
            viewBox="293 126 588 588"
            class="size-full"
            role="img"
            aria-label="LeaSoft logo"
        >
            <image href="/images/lea-soft.png" width="1188" height="1160" />
        </svg>
    </div>
    <div
        class="ml-1 grid flex-1 text-left leading-tight group-data-[collapsible=icon]:hidden"
    >
        <span class="truncate text-base font-semibold">PDP Tracker</span>
        <span class="truncate text-xs text-muted-foreground">by LeaSoft</span>
    </div>
</template>
