import { driver } from 'driver.js'
import 'driver.js/dist/driver.css'

const pageEnhancements = [
    ['[data-google-map-picker]', () => import('./ssb-google-map-picker.js')],
    ['[data-training-session-calendar]', () => import('./training-session-calendar.js')],
]

const loadedPageEnhancements = new Set()
const fontAwesomeStylesheetId = 'ssb-marketplace-font-awesome'

const loadPageEnhancements = () => {
    for (const [selector, load] of pageEnhancements) {
        if (! loadedPageEnhancements.has(selector) && document.querySelector(selector)) {
            loadedPageEnhancements.add(selector)
            load()
        }
    }
}

const loadMarketplaceIcons = () => {
    if (! window.location.pathname.includes('/app/marketplace-categories') || document.getElementById(fontAwesomeStylesheetId)) {
        return
    }

    const stylesheet = document.createElement('link')
    stylesheet.id = fontAwesomeStylesheetId
    stylesheet.rel = 'stylesheet'
    stylesheet.href = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css'
    stylesheet.media = 'print'
    stylesheet.referrerPolicy = 'no-referrer'
    stylesheet.onload = () => {
        stylesheet.media = 'all'
    }

    document.head.append(stylesheet)
}

loadPageEnhancements()
loadMarketplaceIcons()
document.addEventListener('livewire:navigated', () => {
    loadPageEnhancements()
    loadMarketplaceIcons()
})

const ensureSidebarIsVisible = () => {
    const sidebar = document.querySelector('.fi-sidebar')

    if (!sidebar || sidebar.classList.contains('fi-sidebar-open')) {
        return false
    }

    document
        .querySelector('.ssb-page-toolbar__toggle, .fi-sidebar-open-collapse-sidebar-btn')
        ?.click()

    return true
}

const scrollSidebarTargetIntoView = (element) => {
    const sidebar = element?.closest('.fi-main-sidebar')

    if (!sidebar) {
        return
    }

    const scrollContainer = sidebar.querySelector('.fi-sidebar-nav')

    if (!scrollContainer || scrollContainer.scrollHeight <= scrollContainer.clientHeight) {
        return
    }

    const containerRect = scrollContainer.getBoundingClientRect()
    const elementRect = element.getBoundingClientRect()
    const targetScrollTop =
        scrollContainer.scrollTop +
        elementRect.top -
        containerRect.top -
        (scrollContainer.clientHeight - elementRect.height) / 2

    scrollContainer.scrollTo({
        top: Math.max(
            0,
            Math.min(
                targetScrollTop,
                scrollContainer.scrollHeight - scrollContainer.clientHeight,
            ),
        ),
        behavior: 'auto',
    })
}

const normalizeNotificationBellBadge = () => {
    document
        .querySelectorAll('#ssb-tour-notifications .fi-icon-btn-badge-ctn .fi-badge')
        .forEach((badge) => {
            const rawCount = badge.textContent?.trim() ?? ''

            if (rawCount.endsWith('+')) {
                return
            }

            const count = Number.parseInt(rawCount, 10)

            if (Number.isNaN(count)) {
                return
            }

            const displayCount = count > 99 ? '99+' : String(count)

            if (badge.textContent?.trim() !== displayCount) {
                badge.textContent = displayCount
            }
        })
}

const navigationTourSteps = [
    {
        selector: '#ssb-tour-data-master',
        title: '1. Data Master',
        description:
            'Kelola Profil Akademi & Pengaturan untuk identitas Akademi, absensi, dan pengaturan dasar.',
    },
    {
        selector: '#ssb-tour-personel',
        title: '2. Personel',
        description:
            'Kelola Data Official & Pelatih, Absensi Official & Pelatih, dan Daftar Izin Official & Pelatih.',
    },
    {
        selector: '#ssb-tour-siswa',
        title: '3. Siswa',
        description:
            'Kelola Kelompok Usia, Data Siswa, Data Tim, Absensi Siswa, Izin Siswa, dan Cedera.',
    },
    {
        selector: '#ssb-tour-latihan',
        title: '4. Latihan',
        description:
            'Kelola Periode Akademik, Kalender, Buat Jadwal, dan Manajemen Jadwal untuk mengatur latihan.',
    },
    {
        selector: '#ssb-tour-rapor-prestasi',
        title: '5. Rapor & Prestasi',
        description:
            'Kelola Jenis Prestasi, Data Prestasi, dan Data Rapor siswa.',
    },
    {
        selector: '#ssb-tour-keuangan',
        title: '6. Keuangan',
        description:
            'Kelola Jenis Tagihan, Data Beasiswa, Tagihan Siswa, Riwayat Pembayaran, dan Penerima Beasiswa.',
    },
    {
        selector: '#ssb-tour-dompet-digital',
        title: '7. Dompet Digital',
        description:
            'Pantau saldo dan riwayat Dompet Digital, lalu isi Rekening Pencairan. Penarikan diajukan otomatis oleh sistem.',
    },
    {
        selector: '#ssb-tour-toko-merchandise',
        title: '8. Toko Merchandise',
        description:
            'Kelola Kategori Produk, Data Produk, Riwayat Pesanan, dan QRIS Marketplace.',
    },
    {
        selector: '#ssb-tour-manajemen-konten',
        title: '9. Manajemen Konten',
        description:
            'Kelola Banner Beranda dan Data Pengumuman.',
    },
    {
        selector: '#ssb-tour-akun-akses',
        title: '10. Akun & Akses',
        description:
            'Kelola Peran & Izin dan Data Pengguna sesuai tanggung jawab masing-masing.',
    },
]

const listPageSteps = (resourceName) => [
    {
        selector: '.fi-header-actions-ctn',
        title: 'Aksi halaman',
        description: `Gunakan tombol aksi untuk menambah, mengimpor, mengekspor, atau mengelola data ${resourceName}.`,
    },
    {
        selector: '.fi-ta-header-toolbar',
        title: 'Cari dan saring data',
        description:
            'Gunakan pencarian, filter, pengurutan, dan pengaturan kolom untuk menemukan data yang dibutuhkan.',
    },
    {
        selector: '.fi-ta-content-ctn',
        title: 'Daftar data',
        description:
            'Periksa data pada tabel. Buka menu action pada baris untuk melihat, mengubah, atau menjalankan proses yang tersedia.',
    },
]

const pageTourDefinitions = [
    {
        matches: (path) => path === '/app/profile',
        title: 'Profil Akademi & Pengaturan',
        description:
            'Lengkapi identitas Akademi, titik lokasi, dan pengaturan absensi yang digunakan oleh sistem.',
        steps: [
            {
                selector: '.fi-page-content',
                title: 'Pengaturan Akademi',
                description:
                    'Isi data dari bagian atas ke bawah. Periksa kembali lokasi dan pengaturan absensi sebelum menyimpan perubahan.',
            },
            {
                selector: '.fi-form-actions',
                title: 'Simpan perubahan',
                description: 'Simpan perubahan setelah seluruh pengaturan diperiksa.',
            },
        ],
    },
    {
        matches: (path) => path.includes('/app/students/create') || path.includes('/app/students/') && path.endsWith('/edit'),
        title: 'Form Data Siswa',
        description:
            'Lengkapi identitas dan informasi siswa. Data yang tersimpan akan digunakan di modul siswa, tim, latihan, dan laporan.',
        steps: [
            {
                selector: '.fi-fo-component-ctn',
                title: 'Isi data siswa',
                description:
                    'Isi setiap bagian form sesuai data resmi. Perhatikan field wajib dan hubungan akun siswa atau wali.',
            },
            {
                selector: '.fi-form-actions',
                title: 'Simpan data siswa',
                description: 'Periksa kembali data sebelum menyimpan.',
            },
        ],
    },
    {
        matches: (path) => path.startsWith('/app/students'),
        title: 'Data Siswa',
        description:
            'Kelola data siswa sebagai sumber utama untuk tim, absensi, izin, beasiswa, rapor, dan prestasi.',
        steps: listPageSteps('siswa'),
    },
    {
        matches: (path) => path.startsWith('/app/employees') || path === '/app/coaches',
        title: 'Data Official & Pelatih',
        description:
            'Tambahkan Official, tetapkan role, dan hubungkan profil Pelatih sebelum mengatur akses atau tim binaan.',
        steps: listPageSteps('Official dan Pelatih'),
    },
    {
        matches: (path) => path === '/app/scholarships' || path === '/app/scholarship-students',
        title: 'Beasiswa',
        description:
            'Buat kategori beasiswa, tetapkan penerima, dan gunakan rentang tanggal untuk memantau masa berlaku beasiswa.',
        steps: listPageSteps('beasiswa'),
    },
    {
        matches: (path) =>
            path === '/app/player-reports' ||
            path === '/app/player-achievements' ||
            path === '/app/achievement-types',
        title: 'Rapor & Prestasi',
        description:
            'Catat rapor dan prestasi siswa dengan jenis data yang konsisten agar perkembangan siswa mudah ditinjau.',
        steps: listPageSteps('rapor dan prestasi'),
    },
    {
        matches: (path) => path === '/app/age-classes',
        title: 'Kelompok Usia',
        description:
            'Buat kelompok usia terlebih dahulu agar penempatan siswa ke dalam tim memiliki acuan yang konsisten.',
        steps: listPageSteps('kelompok usia'),
    },
    {
        matches: (path) => path.startsWith('/app/squads'),
        title: 'Data Tim',
        description:
            'Buat tim, tetapkan kelompok usia, kelola anggota siswa, dan gunakan import atau export bila diperlukan.',
        steps: listPageSteps('tim'),
    },
    {
        matches: (path) => path === '/app/training-periods',
        title: 'Periode Akademik',
        description:
            'Buat periode akademik dan aktifkan satu periode sebagai acuan jadwal latihan.',
        steps: listPageSteps('periode akademik'),
    },
    {
        matches: (path) => path === '/app/schedules' || path === '/app/jadwal-latihan/massal',
        title: 'Buat Jadwal',
        description:
            'Pilih periode aktif dan tim, kemudian susun jadwal latihan yang akan dipakai dalam sesi dan absensi.',
        steps: [
            {
                selector: '.fi-page-content',
                title: 'Susun jadwal latihan',
                description:
                    'Isi data jadwal dari atas ke bawah. Pada jadwal massal, pilih tim dan hari untuk mengatur jadwal mingguan.',
            },
            ...listPageSteps('jadwal latihan'),
        ],
    },
    {
        matches: (path) => path === '/app/training-sessions',
        title: 'Manajemen Jadwal',
        description:
            'Gunakan kalender untuk melihat sesi latihan, membuka absensi, menjadwalkan ulang, menyelesaikan, atau membatalkan sesi.',
        steps: [
            {
                selector: '.ssb-training-session-calendar__filters',
                title: 'Pilih konteks kalender',
                description: 'Pilih periode dan tim untuk menampilkan sesi yang ingin dikelola.',
            },
            {
                selector: '.ssb-training-session-calendar__calendar',
                title: 'Kalender sesi latihan',
                description:
                    'Klik sesi pada kalender untuk membuka detail dan action sesi yang tersedia.',
            },
        ],
    },
    {
        matches: (path) =>
            path.includes('/app/tournaments') ||
            path.includes('/app/tournament-teams') ||
            path.includes('/app/tournament-matches'),
        title: 'Turnamen',
        description:
            'Buat turnamen, siapkan tim dan roster peserta, lalu catat pertandingan beserta hasilnya.',
        steps: listPageSteps('turnamen'),
    },
    {
        matches: (path) =>
            path.includes('/app/finance-') ||
            path === '/app/bill-types' ||
            path === '/app/billing-rules' ||
            path === '/app/student-fee-overrides',
        title: 'Keuangan',
        description:
            'Kelola tagihan siswa dan periksa riwayat pembayaran dengan filter tanggal atau status yang tersedia.',
        steps: listPageSteps('data keuangan'),
    },
    {
        matches: (path) =>
            path.includes('/app/ssb-wallet-entries') ||
            path.includes('/app/ssb-payout-accounts'),
        title: 'Dompet Digital',
        description:
            'Lihat saldo dan riwayat transaksi. Penarikan diajukan otomatis oleh sistem sesuai pengaturan Platform, jadi pastikan rekening pencairan sudah diisi.',
        steps: listPageSteps('dompet digital'),
    },
    {
        matches: (path) => path.includes('/app/marketplace-'),
        title: 'Toko Merchandise',
        description:
            'Kelola produk dan kategori, siapkan pembayaran QRIS, lalu tindak lanjuti riwayat pesanan.',
        steps: listPageSteps('merchandise'),
    },
    {
        matches: (path) =>
            path.includes('/app/announcements') ||
            path.includes('/app/home-banners') ||
            path === '/app/notifications',
        title: 'Manajemen Konten',
        description:
            'Perbarui konten yang ditampilkan kepada pengguna melalui Banner Beranda dan Data Pengumuman.',
        steps: listPageSteps('konten'),
    },
    {
        matches: (path) => path === '/app/roles' || path === '/app/users',
        title: 'Akun & Akses',
        description:
            'Kelola akun pengguna, role, dan izin fitur sesuai tanggung jawab setiap pengguna.',
        steps: listPageSteps('akun dan akses'),
    },
    {
        matches: (path) => path.includes('/app/injuries') || path.includes('/app/injury-referrals'),
        title: 'Cedera',
        description:
            'Catat cedera siswa dan kelola proses rujukan agar tindak lanjut kesehatan terdokumentasi.',
        steps: listPageSteps('data kesehatan'),
    },
    {
        matches: (path) => path.includes('/app/student-leaves') || path.includes('/app/student-attendances'),
        title: 'Izin & Absensi Siswa',
        description:
            'Periksa pengajuan izin dan catatan absensi siswa berdasarkan data latihan yang tersedia.',
        steps: listPageSteps('izin dan absensi siswa'),
    },
    {
        matches: (path) =>
            path.includes('/app/employee-leaves') ||
            path.includes('/app/employee-attendances') ||
            path.includes('/app/coach-attendances'),
        title: 'Izin & Absensi Official',
        description:
            'Tinjau pengajuan izin dan kehadiran Official serta Pelatih.',
        steps: listPageSteps('izin dan absensi Official'),
    },
]

const getCurrentPageDefinition = () => {
    const path = window.location.pathname.replace(/\/+$/, '') || '/'

    return pageTourDefinitions.find((definition) => definition.matches(path))
}

const appendExistingStep = (steps, step) => {
    const element = document.querySelector(step.selector)

    if (!element) {
        return
    }

    steps.push({
        element,
        popover: {
            title: step.title,
            description: step.description,
            side: step.side ?? 'bottom',
            align: step.align ?? 'start',
        },
    })
}

const applySidebarItemTooltips = () => {
    document
        .querySelectorAll(
            '.fi-sidebar-item-btn, .fi-sidebar-group-dropdown-trigger-btn',
        )
        .forEach((item) => {
            const labelElement = item.querySelector(
                '.fi-sidebar-item-label, .fi-sidebar-group-label',
            )
            const label = labelElement?.textContent?.replace(/\s+/g, ' ').trim()

            if (label && item.getAttribute('title') !== label) {
                item.setAttribute('title', label)
            }

            if (label && labelElement?.getAttribute('title') !== label) {
                labelElement.setAttribute('title', label)
            }
        })
}

const buildPageTourSteps = () => {
    const definition = getCurrentPageDefinition()
    const steps = []

    appendExistingStep(steps, {
        selector: '.fi-page-header-main-ctn',
        title: definition?.title ?? 'Halaman aktif',
        description:
            definition?.description ??
            'Gunakan judul halaman sebagai konteks. Panduan akan menyorot bagian penting yang tersedia pada halaman ini.',
    })

    if (definition) {
        definition.steps.forEach((step) => appendExistingStep(steps, step))
    } else {
        listPageSteps('data halaman').forEach((step) => appendExistingStep(steps, step))
    }

    if (steps.length === 1) {
        appendExistingStep(steps, {
            selector: '.fi-page-content',
            title: 'Area kerja',
            description:
                'Ikuti instruksi pada form atau area kerja ini dari atas ke bawah, lalu gunakan tombol simpan atau action yang tersedia.',
        })
    }

    return steps
}

const startSsbTour = () => {
    const shouldWaitForSidebar = ensureSidebarIsVisible()
    const tourSteps = [
        {
            element: '#ssb-tour-help',
            popover: {
                title: 'Panduan singkat',
                description:
                    'Ikuti tour langkah demi langkah lewat ikon ?. Klik Lanjut untuk melihat menu penting, atau Lewati jika ingin menjelajah sendiri.',
                side: 'bottom',
                align: 'end',
                onCloseClick: () => driverObj.destroy(),
                onPopoverRender: (popover) => {
                    popover.closeButton.textContent = 'Lewati'
                    popover.closeButton.setAttribute('aria-label', 'Lewati panduan')
                    popover.closeButton.style.position = 'static'
                    popover.closeButton.style.margin = '0'
                    popover.closeButton.style.justifySelf = 'start'
                    popover.footer.style.display = 'grid'
                    popover.footer.classList.add('ssb-driver-popover__footer')
                    popover.closeButton.addEventListener('click', () => driverObj.destroy(), { once: true })
                    popover.footer.insertBefore(popover.closeButton, popover.footer.firstChild)

                    if (driverObj.isFirstStep()) {
                        popover.previousButton.disabled = false
                        popover.previousButton.classList.remove('driver-popover-btn-disabled')
                    }
                },
            },
        },
        ...navigationTourSteps
            .filter((step) => document.querySelector(step.selector))
            .map((step) => ({
                element: step.selector,
                popover: {
                    title: step.title,
                    description: step.description,
                    side: 'right',
                    align: 'start',
                },
            })),
    ]

    const driverObj = driver({
        animate: true,
        allowClose: true,
        allowScroll: true,
        overlayColor: '#0f172a',
        overlayOpacity: 0.58,
        stagePadding: 8,
        stageRadius: 14,
        smoothScroll: true,
        popoverClass: 'ssb-driver-popover',
        showProgress: true,
        progressText: '{{current}} dari {{total}}',
        nextBtnText: 'Lanjut',
        prevBtnText: 'Sebelumnya',
        doneBtnText: 'Selesai',
        onPrevClick: () => {
            if (driverObj.isFirstStep()) {
                driverObj.moveTo(tourSteps.length - 1)

                return
            }

            driverObj.movePrevious()
        },
        onHighlightStarted: (element) => scrollSidebarTargetIntoView(element),
        steps: tourSteps,
    })

    if (shouldWaitForSidebar) {
        window.setTimeout(() => driverObj.drive(), 120)
    } else {
        driverObj.drive()
    }
}

window.startSsbTour = startSsbTour

normalizeNotificationBellBadge()
applySidebarItemTooltips()

new MutationObserver(() => {
    normalizeNotificationBellBadge()
    applySidebarItemTooltips()
}).observe(document.body, {
    childList: true,
    characterData: true,
    subtree: true,
})
