import {test, defineExtensionCheckerTests} from '@yireo-extensionchecker/extension-checker';

/**
 * Runs the yireo_extensionchecker:* commands against the Luma theme and checks the storefront
 *
 * See extension-checker-hyva-test.spec.ts for Hyva
 */
test.describe('Extension checker (Luma)', function () {
    defineExtensionCheckerTests('luma');
});
