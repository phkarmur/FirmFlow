<?php

declare(strict_types=1);

namespace FirmFlow;

final readonly class Page
{
    private function __construct(private int $count, private int $pages, private int $page, private int $size, private string $base) {}

    public static function for(int $count, Http $http, string $path, int $defaultSize = 25): self
    {
        $size = self::number($_GET['page_size'] ?? null) ?: $defaultSize;
        $size = min(500, $size);
        $pages = max(1, (int) ceil($count / $size));
        $requested = $_GET['page'] ?? '';
        $page = match ($requested) {
            '' => 1,
            'last' => $pages,
            default => self::number($requested),
        };
        if ($page === false || $page > $pages) {
            Http::json(['detail' => 'Invalid page.'], 404);
        }
        $base = rtrim($http->config['app_url'], '/').$http->url($path);
        $requestPath = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
        if (str_starts_with($path, '/api/') && str_ends_with($requestPath, '/')) {
            $base .= '/';
        }

        return new self($count, $pages, $page, $size, $base);
    }

    private static function number(mixed $value): int|false
    {
        return is_scalar($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
    }

    public function limit(): string
    {
        return ' LIMIT '.$this->size.' OFFSET '.(($this->page - 1) * $this->size);
    }

    public function result(array $rows): array
    {
        return [
            'count' => $this->count, 'total_pages' => $this->pages, 'current_page' => $this->page, 'page_size' => $this->size,
            'next' => $this->page < $this->pages ? $this->link($this->page + 1) : null,
            'previous' => $this->page > 1 ? $this->link($this->page - 1) : null, 'results' => $rows,
        ];
    }

    private function link(int $page): string
    {
        $parameters = $_GET;
        unset($parameters['page']);
        if ($page > 1) {
            $parameters['page'] = $page;
        }
        ksort($parameters);

        return $this->base.($parameters ? '?'.http_build_query($parameters, encoding_type: PHP_QUERY_RFC3986) : '');
    }
}
