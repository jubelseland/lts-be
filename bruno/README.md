# SIMS-SSB PWA API Collection

Collection ini hanya berisi kontrak API yang dikonsumsi satu PWA:

- 00-auth/ — login, actor context, logout, dan password reset.
- 10-student/ — seluruh endpoint Student PWA.
- 20-coach/ — seluruh endpoint Coach PWA, termasuk session attendance dan student leave review.
- 30-employee/ — seluruh endpoint Employee/Custom Role, termasuk manajemen sesi dan kesehatan.
- 90-shared/ — home, notifications, marketplace, dan push token.

Endpoint Platform Web, Web Tenant/Admin, dan public registration tidak termasuk
collection ini.

## Cara pakai

1. Pilih environment local.
2. Isi login dan password. `activeActor` harus sesuai actor yang dimiliki akun
   (`student`, `coach`, atau `employee`). Default local memakai akun
   `dev-coach@ssb.test` dengan actor `coach`. Akun student tersedia pada
   `studentLogin` (email atau NISN); untuk employee custom, ganti `loginEmail` dengan nilai
   `employeeLoginEmail`.
3. Jalankan 00-auth/01-login; token disimpan ke environment variable `token`.
4. Jalankan request sesuai actor. Request actor-specific mengirim header
   X-Active-Actor sesuai domainnya.
5. Untuk Marketplace, isi `marketplaceActor` dengan `student` atau `coach` yang
   dimiliki akun sebelum menjalankan request Marketplace.
6. Isi UUID resource pada environment sebelum menjalankan request detail/mutation. Untuk
   Marketplace, `productSearch`, `categoryId`, `minPrice`, `maxPrice`, `inStock`, dan
   `productSort` dapat diubah untuk menguji filter daftar produk.

`active_actor` adalah actor context API, bukan kode role database. Nilainya tetap
`student`, `coach`, atau `employee`. Role database `siswa` menghasilkan actor
student, role `pelatih` + Coach Profile menghasilkan actor coach, sedangkan role
custom pada Employee menghasilkan actor employee. User yang memiliki lebih dari
satu context harus memilih `active_actor` saat login atau mengirim header
`X-Active-Actor` pada request PWA.

Semua URL menggunakan baseUrl + apiBasePath, default:
http://ssb.test/api/v1.

Payload attendance menggunakan multipart `latitude` dan `longitude`; tambahkan
file field `selfie` bila `attendance_settings.require_selfie=true`. Student QR
attendance mengirim `qr_code` berupa 5 digit angka. Response Coach menyediakan
`qr_code` dan `qr_image`; QR tetap sama selama attendance session masih terbuka
dan menjadi tidak valid setelah attendance ditutup. Download raport menerima
response file.

Dokumen siswa mengikuti `nationality_code` pada response `GET /pwa/student/me`.
Untuk WNI, `GET /pwa/student/documents/types` mengembalikan `family_card`,
`birth_certificate`, `nisn`, `latest_diploma`, `kia`, dan `bpjs_tk`. Untuk WNA,
endpoint yang sama mengembalikan `kitas`, `passport`, dan `latest_diploma` dengan
label bahasa Inggris. Setiap item tipe dokumen memiliki `is_required`,
`is_uploaded`, dan `document_id`. Rapor tidak di-upload melalui endpoint dokumen;
gunakan endpoint `10-student/05-reports` untuk melihat dan mengunduh rapor.
Foto terbaru juga tidak di-upload sebagai student document; gunakan
`/pwa/student/me` atau `/pwa/student/me/photo`.

Request `10-student/07-documents/06-upload-wna.bru` hanya dapat berhasil jika
akun student memiliki `nationality_code: wna`. Request upload biasa memakai
contoh WNI (`family_card`).

Marketplace mencakup kategori, daftar/detail produk, favorit, cart, order, dan
cancel buyer. Request Marketplace dikelompokkan dalam subfolder `01-catalog`,
`02-orders`, `03-favorites`, dan `04-cart`. Cart dapat dipakai sebagai sumber
item saat membuat order dengan `use_cart=true`; tidak ada payment atau pickup
request. Response produk memuat
varian aktif dengan `name`, `sku`, `image_path`, dan array `sizes`. Setiap
ukuran memiliki `id`, `size`, `price`, dan `stock_quantity`; harga ukuran akan
memakai harga dasar produk bila tidak diisi. Produk utama memiliki array
`sizes` langsung di `data`, sedangkan varian tetap berada di `data.variants`.
Untuk cart dan order, varian mengirim `variant_id` serta `variant_size_id`,
sedangkan produk utama mengirim `product_size_id`.

Pengajuan izin hanya dapat dilakukan satu kali per hari untuk setiap siswa,
employee, dan coach. Pengajuan kedua pada hari yang sama mengembalikan HTTP
`409` dengan `error_code: LEAVE_DAILY_LIMIT`; pengajuan dapat dilakukan kembali
pada hari berikutnya. Aturan ini berlaku tanpa melihat status atau periode izin
sebelumnya.

## BTN inbound SNAP

Folder `BTN/` berisi request body contoh untuk callback server-to-server
`POST /snap/v1/transfer-va/inquiry` dan `/snap/v1/transfer-va/payment`.
Payload mengikuti contoh BTN v2.04 yang disanitasi dan bukan VA atau transaksi
aktif. Authenticator inbound SSB masih fail-closed; request Bruno tanpa token dan
signature BTN yang telah dikonfirmasi seharusnya ditolak (`4012401` atau
`4012501`). Folder ini tidak menyediakan mock authentication atau shortcut untuk
mendapatkan response sukses. Jangan arahkan contoh callback sintetis ke BTN DEV
atau production.

Folder `BTN/03-student-pwa-billing/` juga menyediakan salinan koleksi PWA
Student Billing untuk daftar tagihan, detail tagihan, mulai pembayaran BTN VA,
dan status pembayaran. Request ini menuju backend SSB melalui `baseUrl`; bukan
request langsung ke BTN. `POST Start BTN VA Payment` dapat memicu Create VA jika
provider backend aktif, sehingga hanya jalankan terhadap backend local/DEV dan
invoice dummy yang disiapkan. `GET Payment Status` tetap read-only.
