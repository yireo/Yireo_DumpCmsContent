import {test, expect, Page} from '@playwright/test';
import {spawnSync} from 'child_process';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export type Theme = 'luma' | 'hyva';

export type CmsType = 'page' | 'block';

type CmsData = Record<string, string | number | boolean>;

const token = () => process.env.TEST_TOKEN;

const magentoRoot = () => process.env.MAGENTO_ROOT || '/tmp/magento';

/**
 * PHP code that manages CMS pages and blocks and reads dumped files, because the Loki_FunctionalTests configure
 * endpoint has no CMS actions. The arguments are the Magento root, an action and a JSON payload.
 */
const CMS_FIXTURE_PHP = `
[$root, $action, $json] = array_slice($argv, 1);
require $root . '/app/bootstrap.php';
$om = \\Magento\\Framework\\App\\Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(\\Magento\\Framework\\App\\State::class)->setAreaCode('adminhtml');
$data = json_decode($json, true);
[$verb, $type] = explode('-', $action);
if ($verb === 'read') {
    $path = $root . '/var/cms-output/' . basename($data['file']);
    echo json_encode(['exists' => is_file($path), 'content' => is_file($path) ? file_get_contents($path) : null]);
    return;
}
$repository = $om->get($type === 'page'
    ? \\Magento\\Cms\\Api\\PageRepositoryInterface::class
    : \\Magento\\Cms\\Api\\BlockRepositoryInterface::class);
if ($verb === 'delete') {
    $repository->deleteById((int)$data['id']);
    echo json_encode(['id' => (int)$data['id']]);
    return;
}
$entity = isset($data['id'])
    ? $repository->getById((int)$data['id'])
    : $om->create($type === 'page' ? \\Magento\\Cms\\Model\\Page::class : \\Magento\\Cms\\Model\\Block::class);
$entity->addData($data['data']);
$entity->setData('store_id', [0]);
echo json_encode(['id' => (int)$repository->save($entity)->getId()]);
`;

/**
 * Run PHP: Through `docker exec` when PHP lives in another container (PHP_CONTAINER, GitHub Actions),
 * otherwise directly (Hersir, where the Playwright container shares the Magento volume and has PHP)
 */
function runPhp(args: string[]): { status: number, output: string } {
    const phpContainer = (process.env.PHP_CONTAINER ?? '').trim();
    const phpArgs = ['-d', 'memory_limit=-1', ...args];

    const result = phpContainer
        ? spawnSync('docker', ['exec', '-u', 'root', '-w', magentoRoot(), phpContainer, 'php', ...phpArgs], {encoding: 'utf8'})
        : spawnSync('php', phpArgs, {encoding: 'utf8', cwd: magentoRoot()});

    if (result.error) {
        throw result.error;
    }

    return {status: result.status ?? 1, output: (result.stdout ?? '') + (result.stderr ?? '')};
}

export function runMagento(args: string[]): { status: number, output: string } {
    return runPhp([magentoRoot() + '/bin/magento', ...args, '--no-ansi']);
}

function runCmsFixture(action: string, payload: Record<string, unknown>): any {
    const result = runPhp(['-r', CMS_FIXTURE_PHP, '--', magentoRoot(), action, JSON.stringify(payload)]);
    expect(result.status, result.output).toBe(0);

    const jsonLine = result.output.trim().split('\n').pop() ?? '';
    try {
        return JSON.parse(jsonLine);
    } catch (error) {
        throw new Error(`CMS fixture "${action}" returned no JSON: ${result.output.slice(0, 500)}`);
    }
}

export function saveCmsEntity(type: CmsType, data: CmsData, id?: number): number {
    return runCmsFixture('save-' + type, id ? {id, data} : {data}).id;
}

export function deleteCmsEntity(type: CmsType, id: number) {
    runCmsFixture('delete-' + type, {id});
}

export function readDumpFile(file: string): string | null {
    return runCmsFixture('read-file', {file}).content;
}

export function getDumpFileName(type: CmsType, id: number, identifier: string): string {
    return `cms-${type}-${id}-${identifier}.html`;
}

export function dumpCmsContent(includeInactive = false): number {
    const result = runMagento(['cms:dump', ...(includeInactive ? ['--include-inactive'] : [])]);
    expect(result.status, result.output).toBe(0);
    expect(result.output).toContain('Dumping CMS content to var/cms-output');

    const match = result.output.match(/Files written: (\d+)/);
    expect(match, result.output).not.toBeNull();

    return Number(match![1]);
}

/**
 * Dump and read in one retried step: Another worker running cms:dump in between empties var/cms-output
 */
export async function expectDumpFile(file: string, expected: string | null, includeInactive = false) {
    await expect(async () => {
        expect(dumpCmsContent(includeInactive)).toBeGreaterThan(0);
        expect(readDumpFile(file)).toBe(expected);
    }).toPass({timeout: 30000});
}

export function flushPageCache() {
    const result = runMagento(['cache:clean', 'full_page', 'block_html']);
    expect(result.status, result.output).toBe(0);
}

/**
 * The Loki_FunctionalTests configure endpoint resets the theme to Magento/luma when `theme` is missing,
 * so the theme is passed with every call.
 */
export async function configureTheme(page: Page, theme: Theme) {
    const themeName = theme === 'hyva' ? HYVA_THEME : LUMA_THEME;
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {config: JSON.stringify({theme: themeName, config: {}})},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${themeName}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
}

export async function gotoCmsPage(page: Page, identifier: string, expectedStatus = 200) {
    const response = await page.goto('/' + identifier);
    expect(response, 'CMS page response').not.toBeNull();
    expect(response!.status()).toBe(expectedStatus);
}

const uniqueIdentifier = (theme: Theme, name: string): string =>
    `yireo-dump-${theme}-${name}-${Date.now()}-${Math.floor(Math.random() * 10000)}`;

/**
 * Scenarios shared by the Luma and Hyva spec files
 */
export function defineDumpCmsContentTests(theme: Theme) {
    const created: Array<[CmsType, number]> = [];

    const create = (type: CmsType, data: CmsData): number => {
        const id = saveCmsEntity(type, data);
        created.push([type, id]);
        return id;
    };

    test.beforeEach(async function ({page}) {
        await configureTheme(page, theme);
    });

    test.afterEach(function () {
        for (const [type, id] of created.splice(0)) {
            deleteCmsEntity(type, id);
        }
        flushPageCache();
    });

    test('dumps an active CMS page exactly as it is shown in the storefront', async function ({page}) {
        const identifier = uniqueIdentifier(theme, 'page');
        const content = `<div class="yireo-dump-marker bg-red-500 md:flex">Dumped ${identifier}</div>`;
        const id = create('page', {identifier, title: identifier, content, is_active: 1});

        await gotoCmsPage(page, identifier);
        await expect(page.locator('.yireo-dump-marker')).toHaveText(`Dumped ${identifier}`);

        await expectDumpFile(getDumpFileName('page', id, identifier), content);
    });

    test('dumps a CMS block and the CMS page embedding it separately', async function ({page}) {
        const blockIdentifier = uniqueIdentifier(theme, 'block');
        const blockContent = `<p class="yireo-dump-block-marker text-green-700">Block ${blockIdentifier}</p>`;
        const blockId = create('block', {identifier: blockIdentifier, title: blockIdentifier, content: blockContent, is_active: 1});

        const pageIdentifier = uniqueIdentifier(theme, 'with-block');
        const pageContent = `{{widget type="Magento\\Cms\\Block\\Widget\\Block" template="widget/static_block/default.phtml" block_id="${blockId}"}}`;
        const pageId = create('page', {identifier: pageIdentifier, title: pageIdentifier, content: pageContent, is_active: 1});

        await gotoCmsPage(page, pageIdentifier);
        await expect(page.locator('.yireo-dump-block-marker')).toHaveText(`Block ${blockIdentifier}`);

        await expect(async () => {
            expect(dumpCmsContent()).toBeGreaterThan(1);
            expect(readDumpFile(getDumpFileName('block', blockId, blockIdentifier))).toBe(blockContent);
            expect(readDumpFile(getDumpFileName('page', pageId, pageIdentifier))).toBe(pageContent);
        }).toPass({timeout: 30000});
    });

    test('only dumps a disabled CMS page with --include-inactive', async function ({page}) {
        const identifier = uniqueIdentifier(theme, 'disabled');
        const content = `<div class="yireo-dump-marker">Disabled ${identifier}</div>`;
        const id = create('page', {identifier, title: identifier, content, is_active: 0});
        const file = getDumpFileName('page', id, identifier);

        await gotoCmsPage(page, identifier, 404);
        await expect(page.locator('.yireo-dump-marker')).toHaveCount(0);

        await expectDumpFile(file, null);
        await expectDumpFile(file, content, true);
    });

    test('follows updates and removal of a CMS page', async function ({page}) {
        const identifier = uniqueIdentifier(theme, 'update');
        const original = `<div class="yireo-dump-marker">Original ${identifier}</div>`;
        const updated = `<div class="yireo-dump-marker text-xl">Updated ${identifier}</div>`;
        const id = create('page', {identifier, title: identifier, content: original, is_active: 1});
        const file = getDumpFileName('page', id, identifier);

        await gotoCmsPage(page, identifier);
        await expect(page.locator('.yireo-dump-marker')).toHaveText(`Original ${identifier}`);
        await expectDumpFile(file, original);

        saveCmsEntity('page', {content: updated}, id);
        flushPageCache();

        await gotoCmsPage(page, identifier);
        await expect(page.locator('.yireo-dump-marker')).toHaveText(`Updated ${identifier}`);
        await expectDumpFile(file, updated);

        deleteCmsEntity('page', id);
        created.splice(created.findIndex(([type, createdId]) => type === 'page' && createdId === id), 1);
        flushPageCache();

        await gotoCmsPage(page, identifier, 404);
        await expectDumpFile(file, null);
    });
}
