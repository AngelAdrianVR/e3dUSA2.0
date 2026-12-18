// Utilidades para mostrar el historial de versiones de una pre-factura.
// Las versiones vienen ordenadas de la más reciente a la más antigua.

export function documentVersions(document) {
    return [...(document?.versions || [])]
        .sort((a, b) => Number(b.version_number) - Number(a.version_number));
}

export function latestDocumentVersion(document) {
    return documentVersions(document)[0] || null;
}

export function selectedDocumentVersion(document, selectedVersionId) {
    const versions = documentVersions(document);

    if (versions.length) {
        return versions.find((version) => Number(version.id) === Number(selectedVersionId)) || versions[0];
    }

    if (!document) return null;

    // Compatibilidad con documentos que aún no tienen registros de versión.
    return {
        id: null,
        version_number: 1,
        status: document.status || null,
        review_reason: document.review_reason || null,
        reviewed_at: document.reviewed_at || null,
        reviewed_by_name: document.reviewed_by_name || null,
        stamping_requested_at: document.stamping_requested_at || null,
        stamping_requested_by_name: document.stamping_requested_by_name || null,
        uploaded_at: null,
        uploaded_by_name: null,
    };
}

export function isLatestDocumentVersion(document, version) {
    const latest = latestDocumentVersion(document);

    if (!latest || !version) return true;

    return Number(latest.id) === Number(version.id);
}

export function isChangeRequestPending(document) {
    const latest = latestDocumentVersion(document);

    if (latest) {
        return latest.status === 'Cambios solicitados';
    }

    return document?.status === 'Cambios solicitados';
}

export function fileBelongsToVersion(file, version) {
    if (!file || !version) return false;

    const fileVersionId = file.custom_properties?.version_id;

    if (fileVersionId !== undefined && fileVersionId !== null && fileVersionId !== '') {
        return version.id !== null
            && version.id !== undefined
            && Number(fileVersionId) === Number(version.id);
    }

    return Number(version.version_number) === 1;
}

export function filesForVersion(mediaFiles, document, version, kind = 'pdf') {
    if (!document || !version) return [];

    const collection = `${document.type}_${kind}`;

    return (mediaFiles || []).filter((file) =>
        file.collection_name === collection
        && (file.custom_properties?.folio || null) === document.folio
        && fileBelongsToVersion(file, version)
    );
}

export function evidenceForVersion(mediaFiles, document, version) {
    if (!document || !version) return [];

    return (mediaFiles || []).filter((file) =>
        file.collection_name === 'pre_invoice_review_evidence'
        && (file.custom_properties?.folio || null) === document.folio
        && fileBelongsToVersion(file, version)
    );
}

export function hasPreInvoiceFiles(mediaFiles, document) {
    if (!document) return false;

    return (mediaFiles || []).some((file) =>
        file.collection_name === 'pre_invoice_pdf'
        && (file.custom_properties?.folio || null) === document.folio
    );
}

export function versionOptionLabel(version, latest) {
    const isCurrent = latest && Number(latest.id) === Number(version.id);

    return `Versión ${version.version_number}${isCurrent ? ' (actual)' : ''}`;
}
