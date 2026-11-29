import {test, defineExtensionCheckerTests} from '@yireo-extensionchecker/extension-checker';

/**
 * Runs the yireo_extensionchecker:* commands against the Hyva theme and checks the storefront
 *
 * See extension-checker-test.spec.ts for Luma
 */
test.describe('Extension checker (Hyva)', function () {
    defineExtensionCheckerTests('hyva');
});
