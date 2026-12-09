import pluginVue from 'eslint-plugin-vue';
import tseslint from 'typescript-eslint';

export default tseslint.config(
    { ignores: ['vendor/**', 'node_modules/**', 'public/**', 'storage/**', 'bootstrap/cache/**', 'resources/js/lib/generated/**'] },
    ...tseslint.configs.recommended,
    ...pluginVue.configs['flat/recommended'],
    { rules: { 'vue/html-indent': 'off', 'vue/multi-word-component-names': 'off', 'vue/singleline-html-element-content-newline': 'off', 'vue/max-attributes-per-line': 'off', 'vue/html-self-closing': 'off' } },
    { files: ['**/*.vue'], languageOptions: { parserOptions: { parser: tseslint.parser } } },
);
