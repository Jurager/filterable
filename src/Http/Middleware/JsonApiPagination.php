<?php

declare(strict_types=1);

namespace Jurager\Filterable\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Pagination\PaginationState;
use Symfony\Component\HttpFoundation\Response;

/**
 * Takes the page of a list from the JSON:API `page[number]` parameter and links its pages the same way.
 */
class JsonApiPagination
{
    /** Request attribute marking the requests this middleware handles. */
    private const string ATTRIBUTE = 'filterable.json_api_pagination';

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::ATTRIBUTE, true);

        AbstractPaginator::currentPageResolver(static function (string $pageName = 'page') use ($request): int {
            $page = $request->input("$pageName.number", $request->input($pageName));

            return filter_var($page, FILTER_VALIDATE_INT) !== false && (int) $page >= 1 ? (int) $page : 1;
        });

        $this->registerLinks();

        try {
            return $next($request);
        } finally {
            PaginationState::resolveUsing(app());
        }
    }

    /** Only the requests of this middleware are answered differently, so the macro may outlive them. */
    private function registerLinks(): void
    {
        // A macro is bound to the collection it runs on, so what it needs from here is captured.
        $attribute = self::ATTRIBUTE;
        $link = self::link(...);

        AnonymousResourceCollection::macro('paginationInformation', function (Request $request, array $paginated, array $default) use ($attribute, $link): array {
            if (! $request->attributes->get($attribute)) {
                return $default;
            }

            $query = $request->query();
            $information = ['links' => array_map(static fn (?string $url): ?string => $link($url, $query), $default['links'])];

            if (isset($paginated['total'])) {
                $information['meta'] = ['total' => (int) $paginated['total']];
            }

            return $information;
        });
    }

    /** Rewrite ?page=N into ?page[number]=N, keeping the rest of the request query. */
    private static function link(?string $url, array $query): ?string
    {
        if ($url === null) {
            return null;
        }

        [$path, $own] = explode('?', $url, 2) + [1 => ''];

        parse_str($own, $parameters);

        if (is_scalar($parameters['page'] ?? null)) {
            $parameters['page'] = ['number' => $parameters['page']];
        }

        return $path . '?' . str_replace(['%5B', '%5D'], ['[', ']'], http_build_query(array_replace_recursive($query, $parameters)));
    }
}
