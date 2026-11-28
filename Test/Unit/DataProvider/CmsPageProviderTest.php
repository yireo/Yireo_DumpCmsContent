<?php declare(strict_types=1);

namespace Yireo\DumpCmsContent\Test\Unit\DataProvider;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\Data\PageSearchResultsInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use PHPUnit\Framework\TestCase;
use Yireo\DumpCmsContent\DataProvider\CmsPageProvider;

class CmsPageProviderTest extends TestCase
{
    public function testAllPagesAreFetched(): void
    {
        $scenarios = [
            'no items' => [0, 1],
            'exactly one page' => [100, 1],
            'one item more than a page' => [101, 2],
            'three pages' => [250, 3],
        ];

        foreach ($scenarios as $label => [$totalCount, $expectedCalls]) {
            $searchCriteriaBuilder = $this->createSearchCriteriaBuilder($currentPages, $filters);
            $pageRepository = $this->createPageRepository($totalCount);

            $pages = iterator_to_array(
                (new CmsPageProvider($pageRepository, $searchCriteriaBuilder))->getCmsPages(),
                false
            );

            $this->assertCount($totalCount, $pages, $label);
            $this->assertSame(range(1, $expectedCalls), $currentPages, $label);
        }
    }

    public function testActiveFilterIsOnlyAddedWhenInactiveContentIsExcluded(): void
    {
        foreach ([false => [[PageInterface::IS_ACTIVE, 1]], true => []] as $includeInactive => $expectedFilters) {
            $searchCriteriaBuilder = $this->createSearchCriteriaBuilder($currentPages, $filters);
            $pageRepository = $this->createPageRepository(1);

            iterator_to_array(
                (new CmsPageProvider($pageRepository, $searchCriteriaBuilder))->getCmsPages((bool)$includeInactive)
            );

            $this->assertSame($expectedFilters, $filters, 'includeInactive: ' . var_export((bool)$includeInactive, true));
        }
    }

    /**
     * @param int[]|null $currentPages
     * @param array<int, array{string, mixed}>|null $filters
     * @param-out int[] $currentPages
     * @param-out array<int, array{string, mixed}> $filters
     */
    private function createSearchCriteriaBuilder(?array &$currentPages, ?array &$filters): SearchCriteriaBuilder
    {
        $currentPages = [];
        $filters = [];
        $searchCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('addFilter')->willReturnCallback(
            function (string $field, $value) use (&$filters, $searchCriteriaBuilder) {
                $filters[] = [$field, $value];
                return $searchCriteriaBuilder;
            }
        );
        $searchCriteriaBuilder->method('setPageSize')->with(100)->willReturnSelf();
        $searchCriteriaBuilder->method('setCurrentPage')->willReturnCallback(
            function (int $currentPage) use (&$currentPages, $searchCriteriaBuilder) {
                $currentPages[] = $currentPage;
                return $searchCriteriaBuilder;
            }
        );
        $searchCriteriaBuilder->method('create')->willReturnCallback(function () use (&$currentPages) {
            $searchCriteria = new SearchCriteria();
            $searchCriteria->setCurrentPage((int)end($currentPages));
            return $searchCriteria;
        });

        return $searchCriteriaBuilder;
    }

    private function createPageRepository(int $totalCount): PageRepositoryInterface
    {
        $pageRepository = $this->createMock(PageRepositoryInterface::class);
        $pageRepository->method('getList')->willReturnCallback(
            function (SearchCriteria $searchCriteria) use ($totalCount) {
                $offset = ($searchCriteria->getCurrentPage() - 1) * 100;
                $items = [];
                for ($i = $offset; $i < min($offset + 100, $totalCount); $i++) {
                    $items[] = $this->createMock(PageInterface::class);
                }

                $searchResults = $this->createMock(PageSearchResultsInterface::class);
                $searchResults->method('getItems')->willReturn($items);
                $searchResults->method('getTotalCount')->willReturn($totalCount);
                return $searchResults;
            }
        );

        return $pageRepository;
    }
}
