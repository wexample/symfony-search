<?php

namespace Wexample\SymfonySearch\Api\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\Type;
use Wexample\SymfonyApi\Api\Attribute\ApiAccess;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\CustomQueryOption;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\LengthQueryOption;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\SearchQueryOption;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\StringQueryOption;
use Wexample\SymfonyApi\Api\Class\ApiResponse;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;
use Wexample\SymfonyHelpers\Controller\AbstractController;
use Wexample\SymfonyHelpers\Helper\VariableHelper;
use Wexample\SymfonySearch\Api\Normalizer\Entity\SearchResult\DefaultSearchResultNormalizer;
use Wexample\SymfonySearch\Class\SearchQuery;
use Wexample\SymfonySearch\Enum\SearchContext;
use Wexample\SymfonySearch\Service\SearchService;

/**
 * The search, as the collection of one kind of entity.
 *
 * Nothing here is a special route: a result is an entity, so its endpoint is
 * the `list` of that entity, and the `SearchResultRepository.ts` generated from
 * the same class calls it without being told where it is.
 */
#[Route(path: '_api/search-result/', name: 'api_search_result_')]
#[ApiAccess(ApiAccess::CONTROLLER, "each search provider returns what the reader may see, anonymous readers included")]
class SearchResultController extends AbstractApiController
{
    final public const string ROUTE_LIST = 'list';

    final public const string QUERY_OPTION_CONTEXT = VariableHelper::CONTEXT;

    // `filter[scenario]=…`: what narrows the answer, by name (SearchQuery::$filters).
    final public const string QUERY_OPTION_FILTER = 'filter';

    // `type=market` or `type=project,scenario`: the kinds answered (SearchQuery::$types).
    final public const string QUERY_OPTION_TYPE = 'type';

    #[Route(path: 'list', name: self::ROUTE_LIST, methods: AbstractController::ROUTE_OPTIONS_METHOD_ONLY_GET, options: AbstractController::ROUTE_OPTIONS_ONLY_EXPOSE)]
    #[SearchQueryOption(default: '')]
    #[StringQueryOption(key: self::QUERY_OPTION_CONTEXT, default: SearchContext::DEFAULT->value)]
    // Zero rather than a number: the bundle's configured default is what a
    // client saying nothing gets, and it is not this controller's to decide.
    #[LengthQueryOption(default: SearchQuery::MAX_RESULTS_UNSET)]
    #[CustomQueryOption(key: self::QUERY_OPTION_FILTER, constraint: new Type('array'), default: [])]
    #[StringQueryOption(key: self::QUERY_OPTION_TYPE, default: '')]
    public function list(
        Request $request,
        SearchService $searchService,
        DefaultSearchResultNormalizer $normalizer,
    ): ApiResponse {
        $results = $searchService->search(
            new SearchQuery(
                (string) self::getQueryOptionValue($request, VariableHelper::SEARCH, ''),
                (string) self::getQueryOptionValue($request, self::QUERY_OPTION_CONTEXT, SearchContext::DEFAULT->value),
                (int) self::getQueryOptionValue($request, VariableHelper::LENGTH, SearchQuery::MAX_RESULTS_UNSET),
                array_filter(
                    (array) self::getQueryOptionValue($request, self::QUERY_OPTION_FILTER, []),
                    static fn ($value): bool => is_string($value)
                ),
                array_values(array_filter(array_map('trim', explode(',', (string) self::getQueryOptionValue($request, self::QUERY_OPTION_TYPE, ''))))),
            )
        );

        return self::apiResponseCollection(
            $normalizer->normalizeCollection($results)
        );
    }
}
