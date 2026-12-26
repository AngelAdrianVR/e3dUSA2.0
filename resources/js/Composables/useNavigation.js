import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * A Vue Composable to centralize the application's navigation menu structure.
 * This can be used by both the desktop SideNav and the mobile navigation panel.
 * @param {Function} route - The route function from Ziggy.
 * @returns {Object} - A computed property `menus` containing the navigation array.
 */
export function useNavigation(route) {
    const page = usePage();
    
    // Helper function to safely check for user permissions.
    const can = (permission) => page.props.auth.user?.permissions?.includes(permission) ?? false;

    /*
     * El módulo de requisiciones acepta permisos granulares o los definidos en la
     * especificación (almacén, compras, gerencia, pagos). Misma regla que el SideNav.
     */
    const canAccessRequisitions = () => {
        const permissions = page.props.auth.user?.permissions ?? [];
        const accepted = [
            'Ver requisiciones de compra',
            'Crear requisiciones de compra',
            'Editar requisiciones de compra',
            'Autorizar requisiciones de compra',
            'Registrar pagos de requisiciones de compra',
            'Gestionar arribos de requisiciones',
            'Gestión de almacén',
            'Gestión de compras',
            'Gerencia de compras',
            'Hacer pagos',
        ];

        return permissions.some((permission) => accepted.includes(permission));
    };

    // The main navigation structure, returned as a computed property to ensure reactivity.
    const menus = computed(() => [
        {
            label: 'Inicio',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" /></svg>',
            route: route('dashboard'),
            active: route().current('dashboard'),
            dropdown: false,
            show: true
        },
        {
            label: 'Productos',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" /></svg>',
            route: route('catalog-products.index'),
            active: route().current('catalog-products.*'),
            dropdown: false,
            show: can('Ver catalogo de productos')
        },
        {
            label: 'CRM',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3v11.25A2.25 2.25 0 0 0 6 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0 1 18 16.5h-2.25m-7.5 0h7.5m-7.5 0-1 3m8.5-3 1 3m0 0 .5 1.5m-.5-1.5h-9.5m0 0-.5 1.5m.75-9 3-3 2.148 2.148A12.061 12.061 0 0 1 16.5 7.605" /></svg>',
            active: route().current('crm.*') || route().current('quotes.*') || route().current('branches.*') || route().current('sales.*') || route().current('sales-analysis.*'),
            options: [
                { label: 'Análisis de ventas', route: 'sales-analysis.index', active: route().current('sales-analysis.*'), show: can('Ver analisis de ventas'), },
                { label: 'Clientes', route: 'branches.index', active: route().current('branches.*'), show: can('Ver clientes'), },
                { label: 'Cotizaciones', route: 'quotes.index', active: route().current('quotes.*'), show: can('Ver cotizaciones'), },
                { label: 'Órdenes de venta / stock', route: 'sales.index', active: route().current('sales.*'), show: can('Ver ordenes de venta'), },
                { label: 'Cobranza', route: 'billing.dashboard', active: route().current('billing.*'), show: can('Ver facturas'), },
            ],
            dropdown: true,
            show: can('Ver clientes') || can('Ver cotizaciones') || can('Ver ordenes de venta') || can('Ver analisis de ventas')
        },
        {
            label: 'Compras',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" /></svg>',
            active: route().current('suppliers.*') || route().current('purchases.*') || route().current('stock-projection.*') || route().current('stock-reposition.*'),
            options: [
                { label: 'Proveedores', route: 'suppliers.index', active: route().current('suppliers.*'), show: can('Ver proveedores'), },
                { label: 'Órdenes de compra', route: 'purchases.index', active: route().current('purchases.*'), show: can('Ver ordenes de compra'), },
                { label: 'Proyección de compras', route: 'stock-projection.index', active: route().current('stock-projection.*'), show: can('Ver proyección de compras'), },
                { label: 'Productos con bajo stock', route: 'stock-reposition.index', active: route().current('stock-reposition.*'), show: can('Ver productos con bajo stock'), },
                { label: 'Requisiciones', route: 'requisitions.index', active: route().current('requisitions.*'), show: canAccessRequisitions(), },
            ],
            dropdown: true,
            show: can('Ver proveedores') || can('Ver ordenes de compra') || can('Ver proyección de compras') || can('Ver productos con bajo stock') || canAccessRequisitions()
        },
        {
            label: 'Logistica',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" /></svg>',
            active: route().current('shipments.*') || route().current('shipping-rates.*'),
            options: [
                { label: 'Envíos', route: 'shipments.index', show: can('Ver envios'), active: route().current('shipments.index') || route().current('shipments.show'), },
                { label: 'Embarques', route: 'shipments.embarques', show: true, active: route().current('shipments.embarques') || route().current('shipments.embarques.*'), },
                { label: 'Tarifas', route: 'shipping-rates.index', show: can('Ver tarifas'), active: route().current('shipping-rates.*'), },
            ],
            dropdown: true,
            show: true
        },
        {
            label: 'Recursos Humanos',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" /></svg>',
            active: route().current('users.*') || route().current('role-permissions.*') || route().current('bonuses.*') || route().current('holidays.*') || route().current('discounts.*') || route().current('overtime-requests.*') || route().current('authorized-devices.*') || route().current('payrolls.*'),
            options: [
                { label: 'Nóminas', route: 'payrolls.index', active: route().current('payrolls.*'), show: can('Ver nominas'), },
                { label: 'Solicitudes de tiempo adicional', route: 'overtime-requests.index', active: route().current('overtime-requests.*'), show: can('Ver solicitudes de tiempo adicional'), },
                { label: 'Quioscos', route: 'authorized-devices.index', active: route().current('authorized-devices.*'), show: can('Gestionar quioscos'), },
                { label: 'Personal', route: 'users.index', active: route().current('users.*'), show: can('Ver personal'), },
                { label: 'Roles y permisos', route: 'role-permissions.index', active: route().current('role-permissions.*'), show: can('Ver roles y permisos'), },
                { label: 'Bonos', route: 'bonuses.index', active: route().current('bonuses.*'), show: can('Ver bonos'), },
                { label: 'Descuentos', route: 'discounts.index', active: route().current('discounts.*'), show: can('Ver descuentos') },
                { label: 'Dias festivos', route: 'holidays.index', active: route().current('holidays.*'), show: can('Ver dias festivos'), },
            ],
            dropdown: true,
            show: can('Ver roles y permisos') || can('Ver bonos') || can('Ver dias festivos') || can('Gestionar quioscos') || can('Ver solicitudes de tiempo adicional')
        },
        {
            label: 'Diseño',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M9.53 16.122a3 3 0 0 0-5.78 1.128 2.25 2.25 0 0 1-2.4 2.245 4.5 4.5 0 0 0 8.4-2.245c0-.399-.078-.78-.22-1.128Zm0 0a15.998 15.998 0 0 0 3.388-1.62m-5.043-.025a15.994 15.994 0 0 1 1.622-3.395m3.42 3.42a15.995 15.995 0 0 0 4.764-4.648l3.876-5.814a1.151 1.151 0 0 0-1.597-1.597L14.146 6.32a15.996 15.996 0 0 0-4.649 4.763m3.42 3.42a6.776 6.776 0 0 0-3.42-3.42" /></svg>',
            active: route().current('design-orders.*') || route().current('design-authorizations.*'),
            options: [
                { label: 'Órdenes de diseño', route: 'design-orders.index', active: route().current('design-orders.*'), show: true, },
                { label: 'Formatos de autorización de diseño', route: 'design-authorizations.index', active: route().current('design-authorizations.*'), show: true, },
            ],
            dropdown: true,
            show: true
        },
        {
            label: 'Producción',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 0 0 .75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 0 0-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0 1 12 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 0 1-.673-.38m0 0A2.18 2.18 0 0 1 3 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 0 1 3.413-.387m7.5 0V5.25A2.25 2.25 0 0 0 13.5 3h-3a2.25 2.25 0 0 0-2.25 2.25v.894m7.5 0a48.667 48.667 0 0 0-7.5 0M12 12.75h.008v.008H12v-.008Z" /></svg>',
            route: route('productions.index'),
            active: route().current('productions.*'),
            show: true,
            // Tarea de PRODUCCIÓN en proceso del usuario (indicador animado en el menú)
            taskInProgress: page.props.active_production_task ?? null,
        },
        {
            label: 'Proyectos',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z" /></svg>',
            route: route('projects.index'),
            active: route().current('projects.*'),
            dropdown: false,
            show: can('Ver proyectos'),
            // Tarea de proyecto EN PROCESO del usuario (indicador animado en el menú)
            taskInProgress: page.props.active_project_task ?? null,
        },
        {
            label: 'Más',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>',
            active: route().current('machines.*') || route().current('production-costs.*') || route().current('manuals.*') || route().current('sample-trackings.*') || route().current('audits.*') || route().current('stock-movements.*') || route().current('media-library.*') || route().current('diagram.*'),
            options: [
                { label: 'Tutoriales y manuales', route: 'manuals.index', active: route().current('manuals.*'), show: can('Ver tutoriales y manuales'), },
                { label: 'Máquinaria', route: 'machines.index', active: route().current('machines.*'), show: can('Ver maquinas'), },
                { label: 'Procesos de producción', route: 'production-costs.index', active: route().current('production-costs.*'), show: can('Ver costos de produccion'), },
                { label: 'Seguimiento de muestras', route: 'sample-trackings.index', active: route().current('sample-trackings.*'), show: can('Ver muestras'), },
                { label: 'Historial de acciones', route: 'audits.index', active: route().current('audits.*'), show: can('Ver historial de acciones') },
                { label: 'Movimientos de inventario', route: 'stock-movements.index', active: route().current('stock-movements.*'), show: can('Ver almacenes') },
                { label: 'Biblioteca de medios', route: 'media-library.index', active: route().current('media-library.*'), show: true },
                { label: 'Diagrama del proceso', route: 'diagram.index', active: route().current('diagram.*'), show: true },
                { label: 'Cotizador de alfombras', action: 'carpet-calculator', show: true },
                { label: 'Errores o sugerencias', action: 'report', show: true },
                { label: 'Actualizaciones', route: 'admin.releases.index', active: route().current('admin.releases.*'), show: can('Gestionar actualizaciones') },
            ],
            dropdown: true,
            show: true
        },
        {
            label: 'Configuración',
            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>',
            route: route('settings.index'),
            active: route().current('settings.*'),
            dropdown: false,
            show: can('Ver configuraciones'),
        },
    ]);

    return { menus };
}
