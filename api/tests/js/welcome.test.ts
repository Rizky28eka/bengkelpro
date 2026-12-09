import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import Welcome from '../../resources/js/pages/Welcome.vue';

describe('Welcome', () => {
    it('menampilkan nama aplikasi', () => {
        const wrapper = mount(Welcome, { props: { appName: 'BengkelPro' } });
        expect(wrapper.text()).toContain('BengkelPro');
    });
});
