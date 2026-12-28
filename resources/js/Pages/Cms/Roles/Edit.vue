<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import CmsLayout from "@/Layouts/CmsLayout.vue";
import CmsFormHeader from "@/Pages/Cms/components/shared/CmsFormHeader.vue";
import { useI18n } from "@/Composables/useI18n";
import {
    Button,
    Input,
    Label,
    Card,
    CardHeader,
    CardTitle,
    CardDescription,
    CardContent,
} from "@/Components/UI";
import IconComponent from "@/Components/IconComponent/IconComponent.vue";

defineOptions({ layout: CmsLayout });

const { t } = useI18n();

const props = defineProps({
    role: { type: Object, required: true },
});

const form = useForm({ name: props.role.name });

function submit() {
    form.put(`/cms/roles/${props.role.id}`);
}
</script>

<template>
    <Head :title="t('role.edit_role')" />

    <div class="p-4 sm:p-6 space-y-6 w-full">
        <CmsFormHeader
            back-href="/cms/roles"
            :title="t('role.edit_role')"
            :subtitle="`Mengubah konfigurasi nama hak akses peran #${props.role.id}.`"
        >
            <template #actions>
                <Link href="/cms/roles">
                    <Button type="button" variant="outline" size="sm" class="h-8 px-2.5 text-xs sm:h-9 sm:px-3">
                        {{ t("common.cancel") }}
                    </Button>
                </Link>
                <Button
                    type="button"
                    @click="submit"
                    :disabled="form.processing"
                    class="h-8 px-3 text-xs sm:h-9 sm:px-4 bg-red-600 hover:bg-red-700 text-white font-semibold shadow-sm inline-flex items-center gap-1.5"
                >
                    <IconComponent v-if="form.processing" name="Refresh" :size="14" class="animate-spin" />
                    <IconComponent v-else name="Check" :size="14" />
                    {{ t("common.save") }}
                </Button>
            </template>
        </CmsFormHeader>

        <form @submit.prevent="submit" class="space-y-6">
            <Card class="bg-card border-border shadow-sm">
                <CardHeader class="pb-4">
                    <CardTitle class="text-base font-semibold text-foreground">Informasi Peran</CardTitle>
                    <CardDescription class="text-xs text-muted-foreground">
                        Nama peran sistem (contoh: super_admin, editor, penulis, dsb).
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="name" class="text-xs font-medium text-foreground">{{ t("role.name") }} <span class="text-red-500">*</span></Label>
                        <Input
                            id="name"
                            v-model="form.name"
                            :placeholder="t('role.name')"
                            class="text-xs"
                            required
                        />
                        <p v-if="form.errors.name" class="text-xs text-destructive mt-1">
                            {{ form.errors.name }}
                        </p>
                    </div>
                </CardContent>
            </Card>
        </form>
    </div>
</template>
