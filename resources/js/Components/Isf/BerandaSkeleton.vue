<template>
    <div
        class="isf-mobile-gutter mx-auto w-full max-w-[1920px] px-4 pb-10 pt-2 sm:px-6 md:px-8 lg:pt-3 xl:px-12 animate-pulse"
        aria-busy="true"
        aria-label="Memuat beranda"
    >
        <div
            class="flex items-center gap-x-3 border-b border-neutral-300 py-2.5"
        >
            <div class="h-3 w-16 bg-neutral-300"></div>
            <div class="h-3 w-2/5 bg-neutral-200"></div>
        </div>

        <div
            class="mt-4 overflow-hidden border border-neutral-300 bg-neutral-200"
        >
            <div
                class="w-full h-[clamp(180px,26vh,250px)] sm:h-[clamp(240px,33vh,340px)] lg:h-[clamp(280px,40vh,430px)]"
            ></div>
            <div
                class="flex items-center gap-3 border-t border-neutral-300 bg-white px-3 sm:px-4 py-2 min-h-[42px]"
            >
                <div class="h-5 w-20 bg-neutral-300"></div>
                <div class="h-3.5 w-1/2 bg-neutral-200"></div>
            </div>
        </div>

        <div class="mt-6 lg:border lg:border-neutral-300">
            <div
                class="grid grid-cols-1 lg:grid-cols-[minmax(0,23fr)_minmax(0,54fr)_minmax(0,23fr)]"
            >
                <section
                    class="order-1 min-w-0 lg:order-2 lg:border-x lg:border-neutral-300"
                >
                    <div
                        class="flex h-11 items-center gap-2.5 border-b border-neutral-300 px-4 xl:px-[30px]"
                    >
                        <div class="isf-dot-outline" aria-hidden="true"></div>
                        <div class="h-3 w-20 bg-neutral-300"></div>
                    </div>
                    <div class="space-y-4 px-4 pb-6 pt-5 xl:px-[30px]">
                        <div class="mx-auto h-3 w-28 bg-neutral-200"></div>
                        <div class="mx-auto h-10 w-4/5 bg-neutral-300"></div>
                        <div class="mx-auto h-4 w-full bg-neutral-200"></div>
                        <div class="mx-auto h-4 w-5/6 bg-neutral-200"></div>
                        <div
                            class="aspect-[16/9] border border-neutral-300 bg-neutral-200"
                        ></div>
                        <div
                            class="grid grid-cols-1 border-t border-neutral-300 sm:grid-cols-2"
                        >
                            <div
                                v-for="n in 2"
                                :key="n"
                                class="space-y-2 border-b border-neutral-300 py-4 sm:px-4 sm:first:px-0 sm:last:border-l"
                            >
                                <div class="h-3 w-full bg-neutral-200"></div>
                                <div class="h-3 w-3/4 bg-neutral-200"></div>
                            </div>
                        </div>
                    </div>
                </section>

                <section
                    class="order-2 min-w-0 border-t border-neutral-300 lg:order-3 lg:border-t-0"
                >
                    <div
                        class="hidden h-11 border-b border-neutral-300 lg:block"
                    ></div>
                    <div class="px-4 xl:px-[30px]">
                        <div
                            v-for="n in 3"
                            :key="n"
                            class="space-y-3 border-b border-neutral-300 last:border-b-0 py-4 lg:py-5"
                        >
                            <div
                                class="aspect-video border border-neutral-300 bg-neutral-200"
                            ></div>
                            <div class="h-4 w-full bg-neutral-300"></div>
                            <div class="h-3 w-1/3 bg-neutral-200"></div>
                        </div>
                    </div>
                </section>

                <aside
                    class="order-3 min-w-0 border-t border-neutral-300 lg:order-1 lg:border-t-0"
                >
                    <!-- ISF Insight Skeleton -->
                    <div class="space-y-2.5 p-4 xl:px-[30px]">
                        <div class="h-3 w-24 bg-neutral-300"></div>
                        <div class="h-5 w-4/5 bg-neutral-300"></div>
                        <div class="h-3 w-full bg-neutral-200"></div>
                        <div class="h-3 w-3/4 bg-neutral-200"></div>
                        <div
                            class="h-20 border border-neutral-300 bg-neutral-100"
                        ></div>
                    </div>

                    <!-- Top Rank Skeleton (Issue #93) -->
                    <div class="border-t border-neutral-300">
                        <div
                            class="h-11 border-b border-neutral-300 px-4 xl:px-[30px] flex items-center justify-between"
                        >
                            <div class="flex items-center gap-2.5">
                                <div
                                    class="isf-dot-outline"
                                    aria-hidden="true"
                                ></div>
                                <div class="h-3 w-20 bg-neutral-300"></div>
                            </div>
                            <div class="h-3 w-10 bg-neutral-200"></div>
                        </div>
                        <div class="p-4 xl:px-[30px]">
                            <div
                                class="relative w-full h-[360px] border border-neutral-300 bg-neutral-200 overflow-hidden flex flex-col justify-between p-4"
                            >
                                <div class="h-5 w-16 bg-neutral-300"></div>
                                <div class="space-y-2">
                                    <div class="h-4 w-5/6 bg-neutral-400"></div>
                                    <div
                                        class="h-3 w-full bg-neutral-300"
                                    ></div>
                                    <div class="h-3 w-2/3 bg-neutral-300"></div>
                                    <div
                                        class="pt-2 border-t border-neutral-300/60 flex justify-between"
                                    >
                                        <div
                                            class="h-3 w-20 bg-neutral-400"
                                        ></div>
                                        <div
                                            class="h-3 w-14 bg-neutral-400"
                                        ></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>

            <section class="isf-accent-top border-t border-neutral-300">
                <div
                    class="flex h-[3.75rem] items-center justify-between border-b border-neutral-300 px-3 lg:px-4 xl:px-[30px]"
                >
                    <div class="flex items-center gap-2.5">
                        <div class="isf-dot-outline" aria-hidden="true"></div>
                        <div class="h-5 w-36 bg-neutral-300"></div>
                    </div>
                    <div class="h-3 w-16 bg-neutral-200"></div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        v-for="n in 4"
                        :key="n"
                        class="space-y-2.5 border-b border-neutral-300 px-4 py-4 sm:px-3 lg:border-b-0 lg:border-r lg:px-4 lg:py-5 last:border-r-0 xl:px-[30px]"
                    >
                        <div class="aspect-[4/3] bg-neutral-200"></div>
                        <div class="h-5 w-full bg-neutral-300"></div>
                        <div class="h-5 w-4/5 bg-neutral-300"></div>
                        <div class="h-3 w-1/3 bg-neutral-200"></div>
                    </div>
                </div>
            </section>

            <section class="isf-accent-top border-t border-neutral-300">
                <div
                    class="flex h-[3.75rem] items-center gap-2.5 border-b border-neutral-300 px-3 lg:px-4 xl:px-[30px]"
                >
                    <div class="isf-dot-outline" aria-hidden="true"></div>
                    <div class="h-5 w-28 bg-neutral-300"></div>
                    <div class="h-3 w-24 bg-neutral-200"></div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2">
                    <div
                        v-for="n in 2"
                        :key="n"
                        class="space-y-2.5 border-b border-neutral-300 px-4 py-5 last:border-b-0 md:border-b-0 md:px-4 md:first:border-r xl:px-[30px]"
                    >
                        <div class="h-3 w-16 bg-neutral-200"></div>
                        <div class="h-6 w-4/5 bg-neutral-300"></div>
                        <div class="h-3.5 w-full bg-neutral-200"></div>
                        <div class="h-3.5 w-5/6 bg-neutral-200"></div>
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>
