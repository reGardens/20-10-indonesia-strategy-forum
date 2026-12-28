<template>
    <div
        class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 py-6 sm:px-6 sm:py-8 md:px-8 xl:px-12 animate-pulse"
        aria-busy="true"
        aria-label="Memuat koleksi infografik"
    >
        <div class="mb-6 flex items-center justify-between border-b border-neutral-200 pb-4">
            <div class="flex gap-2.5">
                <div class="h-9 w-40 bg-neutral-200 rounded"></div>
                <div class="h-9 w-40 bg-neutral-200 rounded"></div>
            </div>
            <div class="h-4 w-32 bg-neutral-200"></div>
        </div>
        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3 lg:gap-8 xl:grid-cols-4">
            <article v-for="n in 8" :key="n" class="overflow-hidden border border-neutral-300 bg-white shadow-2xs">
                <div class="aspect-[4/3] bg-neutral-200"></div>
                <div class="space-y-3 p-4 sm:p-5">
                    <div class="h-3 w-20 bg-neutral-200"></div>
                    <div class="h-5 w-full bg-neutral-300"></div>
                    <div class="h-5 w-4/5 bg-neutral-300"></div>
                    <div class="h-3 w-1/3 border-t border-neutral-200 pt-3 bg-neutral-200"></div>
                </div>
            </article>
        </div>
    </div>
</template>
