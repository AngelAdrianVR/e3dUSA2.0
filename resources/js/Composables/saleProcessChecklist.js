/**
 * Checklist del proceso de una orden (autorización, producción, testigos,
 * facturación, envío y cierre).
 *
 * Se calcula con los datos ya serializados de la orden (`media`,
 * `invoice_documents`, `production_summary`, `shipments` y estatus), por lo que
 * puede reutilizarse en los detalles de la venta, el detalle de envíos y el index.
 */
export function buildSaleProcessChecklist(sale, options = {}) {
    if (!sale) return [];

    const {
        linkedSampleTracking = null,
        sampleStatus = null,
        sampleStatusSteps = ['Autorizado', 'Enviado', 'Devuelto', 'Aprobado', 'Completado'],
    } = options;

    const media = sale.media ?? [];
    const invoiceDocuments = sale.invoice_documents ?? [];
    const shipments = sale.shipments ?? [];
    const summary = sale.production_summary ?? {};

    const mediaOf = (collection) => media.filter((file) => file.collection_name === collection);
    const filesForDocument = (document, kind) => media.filter((file) =>
        file.collection_name === `${document.type}_${kind}`
        && (file.custom_properties?.folio || null) === document.folio
    );
    const documentHasFiles = (document) =>
        filesForDocument(document, 'pdf').length > 0 || filesForDocument(document, 'xml').length > 0;
    const shipmentEvidence = (shipment, type) => (shipment.media ?? []).filter((file) =>
        file.collection_name === (type === 'received' ? 'shipment-received-evidence' : 'shipment-evidence')
    );

    const preInvoices = invoiceDocuments.filter((document) => document.type === 'pre_invoice');
    const stampedInvoices = invoiceDocuments.filter((document) => document.type === 'invoice');

    const totalProductions = Number(summary.total_productions ?? 0);
    const completedProductions = Number(summary.completed_productions ?? 0);
    const totalTasks = Number(summary.total_tasks ?? 0);
    const completedTasks = Number(summary.completed_tasks ?? 0);

    const productionCreated = totalProductions > 0;
    const productionStarted = !!summary.started_at;
    const productionTasksDone = totalTasks > 0 && completedTasks >= totalTasks;
    const productionFinished = summary.status === 'Terminada'
        || (totalProductions > 0 && completedProductions >= totalProductions);

    // Si la orden no maneja orden de compra, la OCE no es un paso pendiente.
    const oceNotRequired = String(sale.oce_status ?? '').trim().toUpperCase().startsWith('NO MANEJA');
    const oceFiles = mediaOf('oce_media');

    const preInvoiceAccepted = stampedInvoices.length > 0 || preInvoices.some((document) =>
        ['Aceptada', 'Timbrado solicitado'].includes(document.status));
    const invoicePdfLoaded = stampedInvoices.some((document) => filesForDocument(document, 'pdf').length > 0);
    const invoiceXmlLoaded = stampedInvoices.some((document) => filesForDocument(document, 'xml').length > 0);

    const shipmentRegistered = shipments.length > 0;
    const trackingCaptured = shipments.some((shipment) => !!shipment.tracking_guide);
    const shipmentOutEvidence = shipments.some((shipment) => shipmentEvidence(shipment, 'shipment').length > 0);
    const shipmentReceivedEvidence = shipments.some((shipment) => shipmentEvidence(shipment, 'received').length > 0);
    const orderShipped = sale.status === 'Enviada';

    const authorizationGroup = {
        key: 'authorization',
        label: 'Autorización',
        icon: 'fa-solid fa-file-signature',
        accent: 'sky',
        items: [
            {
                label: 'Orden autorizada',
                hint: sale.authorized_at
                    ? `Por ${sale.authorized_user_name ?? 'autorizador'}`
                    : 'Pendiente de autorización',
                done: !!sale.authorized_at,
            },
            {
                label: 'OCE adjunta',
                hint: oceNotRequired
                    ? 'La orden no maneja OC'
                    : (oceFiles.length ? `${oceFiles.length} archivo(s)` : 'Sin archivo de orden de compra'),
                done: oceNotRequired || oceFiles.length > 0,
            },
        ],
    };

    const productionGroup = {
        key: 'production',
        label: 'Producción',
        icon: 'fa-solid fa-industry',
        accent: 'amber',
        items: [
            {
                label: 'Producciones creadas',
                hint: productionCreated ? `${totalProductions} producción(es)` : 'Aún no se registra producción',
                done: productionCreated,
            },
            {
                label: 'Producción iniciada',
                hint: productionStarted ? 'En marcha' : 'Sin iniciar',
                done: productionStarted,
            },
            {
                label: 'Tareas de producción',
                hint: `${completedTasks}/${totalTasks} tareas`,
                done: productionTasksDone,
            },
            {
                label: 'Producción terminada',
                hint: productionFinished ? 'Lista para enviar' : 'En proceso',
                done: productionFinished,
            },
        ],
    };

    const testigosGroup = {
        key: 'testigos',
        label: 'Testigos de producción',
        icon: 'fa-solid fa-camera-retro',
        accent: 'rose',
        items: [
            { collection: 'production_testigo_product', label: 'Imagen del producto', hint: 'Producto terminado' },
            { collection: 'production_testigo_packaging', label: 'Producto empacado', hint: 'Caja abierta' },
            { collection: 'production_testigo_folio', label: 'Folio de producción', hint: 'Etiqueta o folio visible' },
        ].map((item) => ({
            label: item.label,
            hint: item.hint,
            done: mediaOf(item.collection).length > 0,
        })),
    };

    const shippingGroup = {
        key: 'shipping',
        label: 'Envío',
        icon: 'fa-solid fa-truck-fast',
        accent: 'violet',
        items: [
            {
                label: 'Envío registrado',
                hint: shipmentRegistered ? `${shipments.length} envío(s)` : 'Sin envío registrado',
                done: shipmentRegistered,
            },
            {
                label: 'Paquetería y guía',
                hint: trackingCaptured ? 'Guía capturada' : 'Falta capturar la guía',
                done: trackingCaptured,
            },
            {
                label: 'Evidencia de salida',
                hint: 'Foto de la mercancía entregada a la paquetería',
                done: shipmentOutEvidence,
            },
        ],
    };

    if (sale.type === 'muestra') {
        const currentIndex = sampleStatusSteps.indexOf(sampleStatus);
        const willReturn = linkedSampleTracking?.will_be_returned || sampleStatus === 'Devuelto';
        const approvedIndex = willReturn ? 3 : 2;
        const completedIndex = willReturn ? 4 : 3;

        return [
            {
                key: 'authorization',
                label: 'Autorización',
                icon: 'fa-solid fa-file-signature',
                accent: 'sky',
                items: [
                    {
                        label: 'Muestra autorizada',
                        hint: currentIndex >= 0 ? 'Autorizada' : 'Pendiente de autorización',
                        done: currentIndex >= 0,
                    },
                ],
            },
            productionGroup,
            {
                key: 'sample-tracking',
                label: 'Seguimiento de muestra',
                icon: 'fa-solid fa-route',
                accent: 'violet',
                items: [
                    { label: 'Muestra enviada', hint: 'Enviada al cliente', done: currentIndex >= 1 },
                    {
                        label: 'Muestra devuelta',
                        hint: willReturn ? 'Regresa a la empresa' : 'No aplica',
                        done: willReturn ? currentIndex >= 2 : true,
                    },
                    { label: 'Muestra aprobada', hint: 'Aprobada por el cliente', done: currentIndex >= approvedIndex },
                    { label: 'Proceso completado', hint: 'Seguimiento cerrado', done: currentIndex >= completedIndex },
                ],
            },
            {
                key: 'evidence',
                label: 'Evidencias',
                icon: 'fa-solid fa-camera',
                accent: 'rose',
                items: [
                    { label: 'Evidencia de salida', hint: 'Mercancía entregada', done: shipmentOutEvidence },
                    { label: 'Recibido por el cliente', hint: 'Documento de la paquetería', done: shipmentReceivedEvidence },
                ],
            },
        ];
    }

    if (sale.type === 'stock') {
        return [
            authorizationGroup,
            productionGroup,
            shippingGroup,
            {
                key: 'closing',
                label: 'Cierre',
                icon: 'fa-solid fa-flag-checkered',
                accent: 'slate',
                items: [
                    {
                        label: 'Stock terminado',
                        hint: productionFinished ? 'Producto listo' : 'En proceso',
                        done: productionFinished || sale.status === 'Stock Terminado',
                    },
                    {
                        label: 'Recibido por el cliente',
                        hint: 'Documento de la paquetería',
                        done: shipmentReceivedEvidence,
                    },
                    {
                        label: 'Orden marcada como enviada',
                        hint: orderShipped ? 'Enviada' : 'Pendiente de marcar',
                        done: orderShipped,
                    },
                ],
            },
        ];
    }

    return [
        authorizationGroup,
        productionGroup,
        testigosGroup,
        {
            key: 'billing',
            label: 'Facturación',
            icon: 'fa-solid fa-file-invoice-dollar',
            accent: 'emerald',
            items: [
                {
                    label: 'Pre-factura registrada',
                    hint: preInvoices.length ? `${preInvoices.length} folio(s)` : 'Sin folio de pre-factura',
                    done: preInvoices.length > 0,
                },
                {
                    label: 'Archivos de pre-factura',
                    hint: 'PDF y/o XML cargados',
                    done: preInvoices.some((document) => documentHasFiles(document)),
                },
                {
                    label: 'Pre-factura aceptada',
                    hint: preInvoiceAccepted ? 'Aprobada por el cliente' : 'Pendiente de revisión',
                    done: preInvoiceAccepted,
                },
                {
                    label: 'Factura timbrada',
                    hint: stampedInvoices.length ? `${stampedInvoices.length} folio(s)` : 'Sin factura timbrada',
                    done: stampedInvoices.length > 0,
                },
                {
                    label: 'PDF de factura',
                    hint: 'Archivo PDF cargado',
                    done: invoicePdfLoaded,
                },
                {
                    label: 'XML de factura',
                    hint: 'Archivo XML cargado',
                    done: invoiceXmlLoaded,
                },
            ],
        },
        shippingGroup,
        {
            key: 'closing',
            label: 'Cierre',
            icon: 'fa-solid fa-flag-checkered',
            accent: 'slate',
            items: [
                {
                    label: 'Recibido por el cliente',
                    hint: 'Documento de la paquetería',
                    done: shipmentReceivedEvidence,
                },
                {
                    label: 'Orden marcada como enviada',
                    hint: orderShipped ? 'Enviada' : 'Pendiente de marcar',
                    done: orderShipped,
                },
            ],
        },
    ];
}

/**
 * Resume un checklist en conteos y porcentaje de avance.
 */
export function summarizeChecklist(checklist = []) {
    const groups = (checklist || []).filter((group) => group && group.items);
    let completed = 0;
    let total = 0;

    groups.forEach((group) => {
        total += group.items.length;
        completed += group.items.filter((item) => item.done).length;
    });

    return {
        groups,
        completed,
        total,
        percentage: total ? Math.round((completed / total) * 100) : 0,
    };
}
