<?php

namespace GislerCMS\Controller\Admin\Api\Stats;

use Slim\Http\Request;

/**
 * Reads the parameters of a DataTables server-side request.
 * Only values from the given column map end up in SQL, everything else falls back to defaults.
 *
 * @package GislerCMS\Controller\Admin\Api\Stats
 */
trait DataTablesTrait
{
    /**
     * @param Request $request
     * @param array $columns column key as sent by DataTables => SQL expression, e.g. ['created_at' => '`s`.`created_at`']
     * @param string $default key of $columns used if the request asks for an unknown column
     * @return string e.g. "`s`.`created_at` DESC"
     */
    protected function getOrderBy(Request $request, array $columns, string $default): string
    {
        $order = $request->getQueryParam('order');
        $order = is_array($order) && is_array($order[0] ?? null) ? $order[0] : [];
        $requested = $request->getQueryParam('columns');
        $index = $order['column'] ?? null;
        $key = is_array($requested) && is_scalar($index) && is_array($requested[$index] ?? null)
            ? ($requested[$index]['data'] ?? '')
            : '';

        $column = is_string($key) && isset($columns[$key]) ? $columns[$key] : $columns[$default];
        $direction = is_string($order['dir'] ?? null) && strtolower($order['dir']) === 'desc' ? 'DESC' : 'ASC';

        return $column . ' ' . $direction;
    }

    /**
     * @param Request $request
     * @return string e.g. "LIMIT 0, 10"
     */
    protected function getLimit(Request $request): string
    {
        $start = max(0, intval($request->getQueryParam('start')));
        $length = intval($request->getQueryParam('length'));
        if ($length < 1 || $length > 100) {
            $length = 10;
        }
        return sprintf('LIMIT %d, %d', $start, $length);
    }

    /**
     * @param Request $request
     * @return string the search value wrapped for a LIKE condition
     */
    protected function getSearch(Request $request): string
    {
        $search = $request->getQueryParam('search');
        $value = is_array($search) && is_scalar($search['value'] ?? null) ? (string)$search['value'] : '';
        return '%' . $value . '%';
    }

    /**
     * @param Request $request
     * @return int
     */
    protected function getDraw(Request $request): int
    {
        return intval($request->getQueryParam('draw'));
    }

    /**
     * Escapes a value for the HTML output of DataTables
     *
     * @param mixed $value
     * @return string
     */
    protected function escape(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
