import '../css/app.css'

import { createInertiaApp } from '@inertiajs/vue3'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import type { DefineComponent } from 'vue'
import { createApp, h } from 'vue'
import AppLoader from '@/components/ui/AppLoader.vue'
import ToastHost from '@/components/ui/ToastHost.vue'
import { useLoader } from '@/composables/useLoader'
import { setupPageLoader } from '@/lib/pageLoader'
import { ZiggyVue } from 'ziggy-js'
import { initializeTheme } from './composables/useAppearance'
import PortalLayout from '@/layouts/PortalLayout.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'
import AccountLayout from '@/layouts/AccountLayout.vue'
import PublicLayout from '@/layouts/PublicLayout.vue'

import echarts from './plugins/echarts'

import ECharts from 'vue-echarts'

const appName = import.meta.env.VITE_APP_NAME || 'Laravel'

// The global overlay is reserved for page navigations only (see lib/pageLoader.ts).
// Buttons, forms and table refreshes keep their own local loading indicators.
const loader = useLoader()
setupPageLoader()

const layoutFor = (name: string) => {
    if (name.startsWith('auth/')) return AuthLayout
    if (name.startsWith('portal/')) return PortalLayout
    if (name.startsWith('settings/')) return AccountLayout
    if (name === 'Welcome' || name.startsWith('public/')) return PublicLayout
    return undefined
}

createInertiaApp({
    title: (title) => `${title} - ${appName}`,

    resolve: async (name) => {
        const page: any = await resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue'))
        // A page can opt out with `defineOptions({ layout: null })`
        if (page.default.layout === undefined) {
            const layout = layoutFor(name)
            if (layout) page.default.layout = layout
        }
        return page
    },

    setup({ el, App, props, plugin }) {
        const app = createApp({
            render: () => h('div', { class: 'min-h-screen bg-background' }, [
                h(App, props),
                h(ToastHost),
                loader.isLoading.value ? h(AppLoader) : null,
            ]),
        })

        app.directive('click-outside', {
            mounted(el: any, binding: any) {
                el.clickOutsideEvent = (event: MouseEvent) => {
                    if (!(el === event.target || el.contains(event.target))) {
                        binding.value(event)
                    }
                }

                document.addEventListener('click', el.clickOutsideEvent)
            },

            unmounted(el: any) {
                document.removeEventListener('click', el.clickOutsideEvent)
            },
        })

        app.use(plugin)
            .use(ZiggyVue)

        app.component('VChart', ECharts)

        app.config.globalProperties.$echarts = echarts

        app.mount(el)
    },

    progress: false,
})

initializeTheme()