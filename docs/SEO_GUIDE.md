# Panduan SEO & Google Search Console (Indonesia Strategy Forum)

Dokumen ini menjelaskan cara kerja implementasi SEO pada portal publik Indonesia Strategy Forum (ISF), perlindungan indeksasi antara environment **Staging** vs **Production**, serta langkah pendaftaran ke **Google Search Console**.

---

## 1. Pemisahan Environment (`Staging` vs `Production`)

Perilaku crawler mesin pencari diatur otomatis melalui `APP_ENV` oleh [`App\Services\Isf\IsfSeoService`](../app/Services/Isf/IsfSeoService.php):

- **Saat `APP_ENV` bukan `production` (`local`, `staging`, `testing`) ATAU host merupakan domain staging/lokal (`staging.*`, `dev.*`, `localhost`, `127.0.0.1`, `*.test`)**:
  - Tag meta `<meta name="robots" content="noindex, nofollow">` aktif di seluruh halaman publik maupun CMS/Auth.
  - Middleware `AddNonProductionNoIndexHeader` mengirim header HTTP `X-Robots-Tag: noindex, nofollow` di seluruh route web.
  - Endpoint `/robots.txt` mengembalikan:
    ```txt
    User-agent: *
    Disallow: /
    ```
  - Tujuannya agar situs staging (`https://staging.indonesiastrategyforum.com`) **aman diuji** (preview Open Graph, judul halaman, sitemap) tanpa ikut terindeks di Google, bahkan jika `APP_ENV` tidak sengaja diset ke `production` di server staging.

- **Saat `APP_ENV=production` (domain live `https://indonesiastrategyforum.com`)**:
  - Tag meta `<meta name="robots" content="index, follow, max-image-preview:large">` aktif pada seluruh halaman konten publik (`/beranda`, `/politik`, `/hukum`, `/kebijakan-publik`, `/sosok`, `/opini-publik`, `/survei`, `/infografik`, `/media-kit`, serta halaman detailnya).
  - Halaman non-publik/privat (`/register`, `/member*`, `/anggota`) tetap diberi `noindex, nofollow`, sedangkan halaman pencarian (`/pencarian`) diberi `noindex, follow`.
  - Endpoint `/robots.txt` mengizinkan crawl halaman publik, memblokir `/cms/`, `/api/`, `/login`, `/register`, `/member/`, serta mencantumkan URL `Sitemap`.

---

## 2. Generate & Jadwal Sitemap (`sitemap.xml`)

- URL publik di dalam sitemap dikumpulkan oleh `IsfSeoService::buildSitemap()` mencakup:
  - Halaman utama & rubrik (`/beranda`, `/politik`, `/hukum`, `/kebijakan-publik`, `/sosok`, `/opini-publik`, `/survei`, `/infografik`, `/media-kit`)
  - Konten berstatus `terbit`: Artikel (`/artikel/{kategori}/{slug}`), Sosok (`/sosok/{slug}`), Infografik (`/infografik/{slug}`), dan Survei (`/survei/{slug}`).
- Untuk membuat file fisik `public/sitemap.xml` secara manual di server production:
  ```bash
  php artisan sitemap:generate
  ```
- Jadwal otomatis sudah terdaftar mingguan (`weekly()`) di [`routes/console.php`](../routes/console.php).

---

## 3. Langkah Pendaftaran ke Google Search Console (Production)

1. Pastikan `.env` di server production sudah diset:
   ```env
   APP_ENV=production
   APP_URL=https://indonesiastrategyforum.com
   ```
2. Jalankan `php artisan sitemap:generate` (atau pastikan `/sitemap.xml` sudah dapat diakses publik dengan status `200 OK`).
3. Buka [Google Search Console](https://search.google.com/search-console) dan tambahkan properti domain `indonesiastrategyforum.com`.
4. Selesaikan verifikasi kepemilikan domain (DNS TXT record).
5. Buka menu **Sitemaps**, lalu masukkan `https://indonesiastrategyforum.com/sitemap.xml` dan klik **Submit**.
6. Gunakan **URL Inspection** pada URL `https://indonesiastrategyforum.com/beranda` lalu klik **Request Indexing** untuk mempercepat proses crawl pertama kali.
