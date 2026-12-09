import { describe, expect, it } from 'vitest';
import { AxiosError, AxiosHeaders } from 'axios';
import { errorMessage, nextStatus, rupiah } from '../../resources/js/lib/api';

const err = (status: number, data: unknown) =>
    new AxiosError('x', 'ERR', undefined, undefined, {
        status,
        data,
        statusText: '',
        headers: {},
        config: { headers: new AxiosHeaders() },
    });

describe('lib/api', () => {
    it('menerjemahkan galat API', () => {
        expect(errorMessage(err(403, {}))).toBe('Anda tidak berwenang melakukan aksi ini.');
        expect(errorMessage(err(403, { message: 'This action is unauthorized.' }))).toBe(
            'Anda tidak berwenang melakukan aksi ini.',
        );
        expect(
            errorMessage(err(403, { message: 'Dimatikan di mode demo untuk bengkel contoh.' })),
        ).toBe('Dimatikan di mode demo untuk bengkel contoh.');
        expect(errorMessage(err(422, { errors: { amount: ['Melebihi sisa tagihan.'] } }))).toBe(
            'Melebihi sisa tagihan.',
        );
        expect(errorMessage(new Error('x'))).toBe('Terjadi galat. Coba lagi.');
    });
    it('status maju satu langkah dan format rupiah', () => {
        expect(nextStatus.pending).toBe('in_progress');
        expect(nextStatus.picked_up).toBeNull();
        expect(rupiah(75000)).toContain('75.000');
    });
});
