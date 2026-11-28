import {test, defineDumpCmsContentTests} from '@yireo-dumpcmscontent/dump-cms-content';

/**
 * Runs bin/magento cms:dump and compares the dumped files with the CMS content shown in the Luma theme
 *
 * See dump-cms-content-hyva-test.spec.ts for Hyva
 */
test.describe('CMS content dump (Luma)', function () {
    defineDumpCmsContentTests('luma');
});
