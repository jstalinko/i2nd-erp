<template>
  <div class="flex min-h-screen flex-col bg-white text-[#1d1d1f]">
    <NuxtRouteAnnouncer />
    <LayoutSiteHeader />
    <main class="flex-1">
      <NuxtPage />
    </main>
    <LayoutSiteFooter />
  </div>
</template>
