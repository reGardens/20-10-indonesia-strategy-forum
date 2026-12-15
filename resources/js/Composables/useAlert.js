/**
 * useAlert Composable
 * Global SweetAlert2 wrapper untuk notifikasi dan confirmation modal.
 * Digunakan di semua halaman CMS.
 */
import Swal from 'sweetalert2';

const Toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3000,
    timerProgressBar: true,
});

/**
 * Show success notification toast.
 * @param {string} message
 */
export function alertSuccess(message = 'Berhasil disimpan!') {
    Toast.fire({ icon: 'success', title: message });
}

/**
 * Show error notification toast.
 * @param {string} message
 */
export function alertError(message = 'Terjadi kesalahan!') {
    Toast.fire({ icon: 'error', title: message });
}

/**
 * Show warning notification toast.
 * @param {string} message
 */
export function alertWarning(message = 'Perhatian!') {
    Toast.fire({ icon: 'warning', title: message });
}

/**
 * Show confirmation modal before action.
 * @param {object} options
 * @param {string} options.title - Modal title
 * @param {string} options.text - Modal description
 * @param {string} options.confirmText - Confirm button text
 * @param {string} options.cancelText - Cancel button text
 * @returns {Promise<boolean>} true if confirmed
 */
export async function confirmAction({
    title = 'Konfirmasi',
    text = 'Apakah Anda yakin ingin melanjutkan?',
    confirmText = 'Ya, Lanjutkan',
    cancelText = 'Batal',
    icon = 'question',
} = {}) {
    const result = await Swal.fire({
        title,
        text,
        icon,
        showCancelButton: true,
        confirmButtonColor: '#E10600', // ISF red (white text 4.98:1)
        cancelButtonColor: '#6b7280', // gray-500
        confirmButtonText: confirmText,
        cancelButtonText: cancelText,
        reverseButtons: true,
    });

    return result.isConfirmed;
}

/**
 * Show confirmation for save action.
 * @returns {Promise<boolean>}
 */
export async function confirmSave() {
    return confirmAction({
        title: 'Simpan Data',
        text: 'Apakah Anda yakin ingin menyimpan perubahan?',
        confirmText: 'Ya, Simpan',
        icon: 'question',
    });
}

/**
 * Show confirmation for delete action.
 * @param {string} itemName
 * @returns {Promise<boolean>}
 */
export async function confirmDelete(itemName = 'item ini') {
    return confirmAction({
        title: 'Hapus Data',
        text: `Apakah Anda yakin ingin menghapus ${itemName}? Tindakan ini tidak dapat dibatalkan.`,
        confirmText: 'Ya, Hapus',
        icon: 'warning',
    });
}

function escapeHtml(value = '') {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function buildTaxonomyDetailParts(usage = {}) {
    const parts = [];
    if (Number(usage.articles) > 0) parts.push(`${usage.articles} Artikel`);
    if (Number(usage.letters) > 0) parts.push(`${usage.letters} Artikel by Member`);
    if (Number(usage.infographics) > 0) parts.push(`${usage.infographics} Infografik`);
    if (Number(usage.member_reports) > 0) parts.push(`${usage.member_reports} Laporan Anggota`);
    if (Number(usage.tokoh) > 0) parts.push(`${usage.tokoh} Profil Sosok`);
    if (Number(usage.subcategories) > 0) parts.push(`${usage.subcategories} Sub-Kategori`);
    return parts;
}

/**
 * Show warning popup before editing a Kategori, Sub-Kategori, or Kategori Sosok
 * that has connected articles / content.
 * @returns {Promise<boolean>}
 */
export async function confirmTaxonomyEdit({ entityLabel = 'Kategori', name = '', usage = {} } = {}) {
    const total = Number(usage.total) || 0;
    const subCount = Number(usage.subcategories) || 0;
    if (total === 0 && subCount === 0) return true;

    const parts = buildTaxonomyDetailParts(usage);
    const detailHtml = parts.length ? ` <strong>(${escapeHtml(parts.join(', '))})</strong>` : '';
    const safeLabel = escapeHtml(entityLabel.toLowerCase());
    const safeName = escapeHtml(name);

    const result = await Swal.fire({
        title: `Perhatian Sebelum Mengubah ${entityLabel}`,
        html: `Terdapat banyak artikel &amp; konten lain yang terhubung dengan ${safeLabel} &quot;${safeName}&quot;${detailHtml}. Jika Anda melanjutkan edit dan mengubah nama/slug, seluruh artikel &amp; konten yang terhubung tersebut juga akan otomatis ikut berubah mengikuti ${safeLabel} yang baru.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#E10600',
        cancelButtonColor: '#6b7280',
        confirmButtonText: 'Ya, Lanjutkan Edit',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    });

    return result.isConfirmed;
}

/**
 * Show warning popup blocking deletion when a Kategori, Sub-Kategori, or Kategori Sosok
 * still has connected articles / content.
 */
export async function alertTaxonomyDeleteBlocked({ entityLabel = 'Kategori', name = '', usage = {} } = {}) {
    const parts = buildTaxonomyDetailParts(usage);
    const detailHtml = parts.length ? ` <strong>(${escapeHtml(parts.join(', '))})</strong>` : '';
    const safeEntity = escapeHtml(entityLabel);
    const safeName = escapeHtml(name);

    await Swal.fire({
        title: `Tidak Dapat Menghapus ${entityLabel}`,
        html: `${safeEntity} &quot;${safeName}&quot; masih terhubung dengan artikel &amp; konten lainnya${detailHtml}. Harap pindahkan terlebih dahulu kategori &amp; sub-kategori artikel atau konten terkait ke pilihan lain sebelum menghapus.`,
        icon: 'warning',
        confirmButtonColor: '#E10600',
        confirmButtonText: 'Mengerti',
    });
}

/**
 * Show warning popup before deactivating a Kategori / Sub-Kategori menu toggle
 * that still has connected articles (matching edit/delete SweetAlert2 style).
 * @returns {Promise<boolean>}
 */
export async function confirmTaxonomyToggleDeactivate({ entityLabel = 'Sub-Kategori', name = '', usage = {} } = {}) {
    const parts = buildTaxonomyDetailParts(usage);
    const detailHtml = parts.length ? ` <strong>(${escapeHtml(parts.join(', '))})</strong>` : '';
    const safeEntity = escapeHtml(entityLabel);
    const safeLabel = escapeHtml(entityLabel.toLowerCase());
    const safeName = escapeHtml(name);

    const result = await Swal.fire({
        title: `Nonaktifkan ${entityLabel} dari Menu`,
        html: `${safeEntity} &quot;${safeName}&quot; saat ini masih terhubung dengan artikel &amp; konten lainnya${detailHtml}. Jika Anda melanjutkan menonaktifkan ${safeLabel} ini dari menu, seluruh artikel terkait akan disembunyikan dari landing page (status diubah menjadi draf).`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#E10600',
        cancelButtonColor: '#6b7280',
        confirmButtonText: 'Ya, Nonaktifkan & Sembunyikan',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    });

    return result.isConfirmed;
}

export function useAlert() {
    return {
        alertSuccess,
        alertError,
        alertWarning,
        confirmAction,
        confirmSave,
        confirmDelete,
        confirmTaxonomyEdit,
        alertTaxonomyDeleteBlocked,
        confirmTaxonomyToggleDeactivate,
    };
}
