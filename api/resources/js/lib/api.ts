import axios, { AxiosError } from 'axios';

// Tipe dibangkitkan dari api/openapi.json (lihat docs/implementasi.md, T1.5). Jangan diubah tangan.
export type { Customer } from './generated/models/customer';
export type { Vehicle } from './generated/models/vehicle';
export type { CatalogItem } from './generated/models/catalog-item';
export type { ReportDaily200ResponseData as DailyReport } from './generated/models/report-daily200-response-data';
export type { ReminderIndex200ResponseDataInner as ReminderRow } from './generated/models/reminder-index200-response-data-inner';
export type { WorkOrderIndex200ResponseDataInner as WorkOrderRow } from './generated/models/work-order-index200-response-data-inner';
export type { WorkOrderShow200ResponseData as WorkOrderDetail } from './generated/models/work-order-show200-response-data';
export type { WorkOrderInvoice200ResponseData as Invoice } from './generated/models/work-order-invoice200-response-data';
export type { VehicleHistory200ResponseData as VehicleHistory } from './generated/models/vehicle-history200-response-data';
export type { DashboardShow200ResponseData as Dashboard } from './generated/models/dashboard-show200-response-data';
export type { EstimatePublicShow200ResponseData as PublicEstimate } from './generated/models/estimate-public-show200-response-data';
export type { EstimateStore201ResponseData as Estimate } from './generated/models/estimate-store201-response-data';
export type { WarrantyIndex200ResponseDataInner as Warranty } from './generated/models/warranty-index200-response-data-inner';
export type { PurchasingIndex200ResponseDataInner as PurchaseOrder } from './generated/models/purchasing-index200-response-data-inner';
export type { InspectionSave200ResponseData as Inspection } from './generated/models/inspection-save200-response-data';
export type { InspectionShow200ResponseDataItemsInner as InspectionItem } from './generated/models/inspection-show200-response-data-items-inner';
export type { CustomerShow200ResponseData as CustomerDetail } from './generated/models/customer-show200-response-data';

/**
 * Klien API untuk halaman web. Memakai sesi (cookie) yang sama dengan halaman, lewat Sanctum.
 * Semua aturan akses ditegakkan server; antarmuka hanya menampilkan.
 */
export const http = axios.create({
    baseURL: '/api/v1',
    withCredentials: true,
    withXSRFToken: true,
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
});

export type Paginated<T> = { data: T[]; total: number; current_page: number; last_page: number };

/** Mengubah galat API menjadi pesan berbahasa Indonesia yang bisa ditampilkan. */
export function errorMessage(e: unknown): string {
    if (e instanceof AxiosError && e.response) {
        const body = e.response.data as { message?: string; errors?: Record<string, string[]> };
        if (e.response.status === 403) {
            // pesan khusus (mis. mode demo) ditampilkan; pesan bawaan framework diganti
            return body.message && !/unauthorized/i.test(body.message)
                ? body.message
                : 'Anda tidak berwenang melakukan aksi ini.';
        }
        if (e.response.status === 404) return 'Data tidak ditemukan.';
        if (body.errors) return Object.values(body.errors).flat().join(' ');
        if (body.message) return body.message;
    }
    return 'Terjadi galat. Coba lagi.';
}

export const rupiah = (n: number): string =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(n);

export const statusLabel: Record<string, string> = {
    pending: 'Menunggu',
    in_progress: 'Dikerjakan',
    done: 'Selesai',
    picked_up: 'Diambil',
    cancelled: 'Dibatalkan',
};

export const nextStatus: Record<string, string | null> = {
    pending: 'in_progress',
    in_progress: 'done',
    done: 'picked_up',
    picked_up: null,
    cancelled: null,
};
