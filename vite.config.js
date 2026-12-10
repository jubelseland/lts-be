import { defineConfig } from 'vite'
import laravel, { refreshPaths } from 'laravel-vite-plugin'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/marketing.css',
                'resources/js/app.js',
                'resources/js/filament-firebase-messaging.js',
                'resources/js/lts-tenant-switcher.js',
                'resources/js/landing.js',
                'resources/css/filament/admin/theme.css',
                'resources/css/filament/lts/theme.css',
                'resources/css/filament/ssb/theme.css',
                'resources/js/ssb-tour.js',
            ],
            refresh: [
                ...refreshPaths,
                'app/Filament/**',
                'app/Forms/Components/**',
                'app/Livewire/**',
                'app/Infolists/Components/**',
                'app/Providers/Filament/**',
                'app/Tables/Columns/**',
            ],
        }),
        tailwindcss(),
    ],
})
