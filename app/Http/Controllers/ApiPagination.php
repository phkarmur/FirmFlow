<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ApiPagination
{
    public function paginate(Request $request, EloquentBuilder|Builder $query, callable $serialize): array
    {
        $rawSize = $request->query('page_size');
        $parsedSize = is_scalar($rawSize) ? filter_var($rawSize, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $size = $parsedSize === false ? 25 : min(500, $parsedSize);
        $base = $query instanceof EloquentBuilder ? $query->toBase() : $query;
        $total = $base->getCountForPagination();
        $pages = max(1, (int) ceil($total / $size));
        $requested = $request->query('page');

        $page = match ($requested) {
            null, '' => 1,
            'last' => $pages,
            default => is_scalar($requested) ? filter_var($requested, FILTER_VALIDATE_INT) : false,
        };

        if ($page === false || $page < 1 || $page > $pages) {
            throw new NotFoundHttpException('Invalid page.');
        }

        $queryParameters = $request->query();
        unset($queryParameters['page']);

        return [
            'count' => $total,
            'total_pages' => $pages,
            'current_page' => $page,
            'page_size' => $size,
            'next' => $page < $pages ? $this->link($request, $queryParameters, $page + 1) : null,
            'previous' => $page > 1 ? $this->link($request, $queryParameters, $page - 1) : null,
            'results' => (clone $query)->forPage($page, $size)->get()->map($serialize)->all(),
        ];
    }

    private function link(Request $request, array $query, int $page): string
    {
        if ($page > 1) {
            $query['page'] = $page;
        }

        ksort($query);
        $base = $request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo();

        return $query === [] ? $base : $base.'?'.Arr::query($query);
    }
}
