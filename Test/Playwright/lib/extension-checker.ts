import {test as baseTest, expect, Page} from '@playwright/test';
import {spawnSync} from 'child_process';

export {expect};

export const HYVA_THEME = 'Hyva/default-csp';

export const PRODUCT = {sku: 'yireo-extensionchecker-product', name: 'Yireo ExtensionChecker Product'};

export const PRODUCT_URL = '/' + PRODUCT.sku + '.html';

export type Theme = 'luma' | 'hyva';

export const themeModules: Record<Theme, string> = {
    luma: 'Magento_Theme',
    hyva: 'Hyva_Theme',
};

const token = () => process.env.TEST_TOKEN;

export const test = baseTest.extend<{ pageErrors: string[] }>({
    pageErrors: async ({page}, use) => {
        const pageErrors: string[] = [];
        page.on('pageerror', error => pageErrors.push(error.message));
        await use(pageErrors);
    },
});

/**
 * Run bin/magento: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume and has PHP)
 */
export function runMagento(args: string[]): { status: number, stdout: string, stderr: string } {
    const magentoRoot = process.env.MAGENTO_ROOT || '/tmp/magento';
    const phpContainer = (process.env.PHP_CONTAINER ?? '').trim();
    const magentoArgs = ['-d', 'memory_limit=-1', magentoRoot + '/bin/magento', ...args, '--no-ansi'];

    const result = phpContainer
        ? spawnSync('docker', ['exec', '-u', 'root', '-w', magentoRoot, phpContainer, 'php', ...magentoArgs], {encoding: 'utf8', maxBuffer: 64 * 1024 * 1024})
        : spawnSync('php', magentoArgs, {encoding: 'utf8', cwd: magentoRoot, maxBuffer: 64 * 1024 * 1024});

    if (result.error) {
        throw result.error;
    }

    return {status: result.status ?? 1, stdout: result.stdout ?? '', stderr: result.stderr ?? ''};
}

export function runMagentoJson(args: string[], allowedStatuses: number[] = [0]): any {
    const result = runMagento([...args, '--format=json']);
    const details = `bin/magento ${args.join(' ')} exited with ${result.status}: ${result.stderr}${result.stdout}`.slice(0, 2000);
    expect(allowedStatuses, details).toContain(result.status);

    try {
        return JSON.parse(result.stdout);
    } catch (error) {
        throw new Error('No JSON output of ' + details);
    }
}

/**
 * Configure the store via the Loki_FunctionalTests endpoint
 *
 * The endpoint falls back to Magento/luma whenever `theme` is missing, so a Hyva run must pass it every time
 */
export async function configureStore(page: Page, theme: Theme) {
    const requestData: Record<string, any> = {product: PRODUCT};
    if (theme === 'hyva') {
        requestData.theme = HYVA_THEME;
    }

    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {config: JSON.stringify(requestData)},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    const errors: string[] = [...(data.error ? [String(data.error)] : []), ...(data.result?.theme?.errors ?? [])];
    if (theme === 'hyva') {
        test.skip(errors.some(error => error.includes(`Theme "${HYVA_THEME}" not found`)), `Hyvä theme "${HYVA_THEME}" is not installed`);
    }

    if (errors.length > 0) {
        throw new Error('Configure error: ' + errors.join(', '));
    }
}

export async function expectThemeIsRendered(page: Page, theme: Theme, url: string) {
    const response = await page.goto(url);
    expect(response?.status(), `Status of ${url}`).toBe(200);
    await expect(page.locator('body')).toBeVisible();

    const hasRequireJs = await page.evaluate(() => typeof (window as any).require === 'function');
    expect(hasRequireJs, `RequireJS on ${url}`).toBe(theme === 'luma');
}

/**
 * Scenarios shared by the Luma and Hyva spec files: The module only adds CLI commands, so these tests check that the
 * commands work for the theme module in use and that the storefront keeps rendering with the module enabled
 */
export function defineExtensionCheckerTests(theme: Theme) {
    test.beforeEach(async function ({page}) {
        await configureStore(page, theme);
    });

    test('renders the storefront with the module enabled', async function ({page, pageErrors}) {
        await expectThemeIsRendered(page, theme, '/');
        await expectThemeIsRendered(page, theme, PRODUCT_URL);
        await expect(page.locator('body')).toContainText(PRODUCT.name);
        expect(pageErrors).toEqual([]);
    });

    test('lists this module and the theme module as enabled', async function ({page}) {
        const rows: string[][] = runMagentoJson(['yireo_extensionchecker:list:modules']);
        const statuses = Object.fromEntries(rows.map(row => [row[0], row[1]]));

        expect(statuses['Yireo_ExtensionChecker']).toBe('enabled');
        expect(statuses[themeModules[theme]]).toBe('enabled');

        await expectThemeIsRendered(page, theme, '/');
    });

    test('scans the theme module and keeps the storefront working', async function ({page, pageErrors}) {
        test.setTimeout(Math.max(test.info().timeout, 180000));

        const messages: any[] = runMagentoJson(
            ['yireo_extensionchecker:scan', '--module=' + themeModules[theme], '--skip-license-check'],
            [0, 1]
        );
        expect(Array.isArray(messages)).toBe(true);
        for (const message of messages) {
            expect(Object.keys(message).sort()).toEqual(['group', 'message', 'module', 'suggestion']);
            expect(message.group).not.toBe('GROUP_EXCEPTION');
        }

        const dependencies: any[] = runMagentoJson(['yireo_extensionchecker:list-dependencies', '--module=' + themeModules[theme]]);
        expect(dependencies.map(dependency => dependency['component-name'])).not.toContain(themeModules[theme]);

        await expectThemeIsRendered(page, theme, '/');
        await expectThemeIsRendered(page, theme, PRODUCT_URL);
        expect(pageErrors).toEqual([]);
    });
}
