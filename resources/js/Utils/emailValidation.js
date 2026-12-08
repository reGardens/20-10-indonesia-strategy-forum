/**
 * Validasi alamat email di sisi klien untuk mencegah typo domain webmail
 * (seperti gmail.cm, gmail.con, gamil.com) maupun format domain tidak valid.
 */

export const COMMON_TYPO_DOMAINS = {
    "gmail.cm": "gmail.com",
    "gmail.con": "gmail.com",
    "gmail.co": "gmail.com",
    "gmail.om": "gmail.com",
    "gmail.cmo": "gmail.com",
    "gmail.cpm": "gmail.com",
    "gmail.cim": "gmail.com",
    "gmail.vom": "gmail.com",
    "gmail.xom": "gmail.com",
    "gmail.comm": "gmail.com",
    "gmail.ocm": "gmail.com",
    "gmai.com": "gmail.com",
    "gamil.com": "gmail.com",
    "gmial.com": "gmail.com",
    "gnail.com": "gmail.com",
    "gmal.com": "gmail.com",
    "gimail.com": "gmail.com",
    "gmaill.com": "gmail.com",
    "gmaik.com": "gmail.com",
    "yahoo.cm": "yahoo.com",
    "yahoo.con": "yahoo.com",
    "yahoo.om": "yahoo.com",
    "yahoo.cmo": "yahoo.com",
    "yahoo.cpm": "yahoo.com",
    "yahoo.comm": "yahoo.com",
    "yaho.com": "yahoo.com",
    "yahooo.com": "yahoo.com",
    "yhoo.com": "yahoo.com",
    "yaoo.com": "yahoo.com",
    "yahho.com": "yahoo.com",
    "yahoo.co.cm": "yahoo.co.id",
    "yahoo.co.con": "yahoo.co.id",
    "yahoo.co.om": "yahoo.co.id",
    "hotmail.cm": "hotmail.com",
    "hotmail.con": "hotmail.com",
    "hotmail.om": "hotmail.com",
    "hotmail.cmo": "hotmail.com",
    "hotmai.com": "hotmail.com",
    "hotmal.com": "hotmail.com",
    "outlook.cm": "outlook.com",
    "outlook.con": "outlook.com",
    "outlook.om": "outlook.com",
    "outlook.cmo": "outlook.com",
    "outlok.com": "outlook.com",
    "outllok.com": "outlook.com",
    "icloud.cm": "icloud.com",
    "icloud.con": "icloud.com",
    "icloud.om": "icloud.com",
    "iclod.com": "icloud.com",
    "live.cm": "live.com",
    "live.con": "live.com",
};

export const INVALID_TYPO_TLDS = new Set([
    "con",
    "cmo",
    "cpm",
    "vom",
    "xom",
    "cim",
    "comm",
    "ocm",
    "coom",
    "cmom",
]);

const EMAIL_FORMAT_REGEX = /^[^\s@]+@[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/;

/**
 * Mengembalikan pesan error berbahasa Indonesia jika email tidak valid, atau null jika valid.
 *
 * @param {string} email
 * @returns {string|null}
 */
export function validateEmailAddress(email) {
    const normalized = String(email || "").trim().toLowerCase();
    if (!normalized) {
        return "Alamat email wajib diisi.";
    }

    if (normalized.includes("..") || !EMAIL_FORMAT_REGEX.test(normalized)) {
        return "Format alamat email tidak valid.";
    }

    const parts = normalized.split("@");
    if (parts.length !== 2) {
        return "Format alamat email tidak valid.";
    }

    const [, domain] = parts;
    const domainLabels = domain.split(".");
    if (domainLabels.some((label) => !label || label.startsWith("-") || label.endsWith("-"))) {
        return "Format domain email tidak valid.";
    }

    const tld = domainLabels[domainLabels.length - 1];
    if (Object.prototype.hasOwnProperty.call(COMMON_TYPO_DOMAINS, domain)) {
        const suggestion = COMMON_TYPO_DOMAINS[domain];
        return `Domain email '${domain}' tidak valid atau salah ketik. Maksud Anda @${suggestion}?`;
    }

    if (INVALID_TYPO_TLDS.has(tld)) {
        return `Ekstensi domain email '.${tld}' tidak valid. Periksa kembali penulisan email Anda.`;
    }

    return null;
}
