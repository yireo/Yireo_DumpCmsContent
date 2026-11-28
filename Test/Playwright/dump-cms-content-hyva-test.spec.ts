import {test, defineDumpCmsContentTests} from '@yireo-dumpcmscontent/dump-cms-content';

/**
 * Runs bin/magento cms:dump and compares the dumped files with the CMS content shown in the Hyva theme
 *
 * See dump-cms-content-test.spec.ts for Luma
 */
test.describe('CMS content dump (Hyva)', function () {
    defineDumpCmsContentTests('hyva');
});
