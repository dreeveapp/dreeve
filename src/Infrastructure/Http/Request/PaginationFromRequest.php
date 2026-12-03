<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request;

use App\Infrastructure\Repository\Pagination;
use App\Infrastructure\Serialization\Input;
use Symfony\Component\HttpFoundation\Request;

trait PaginationFromRequest
{
    private const int DEFAULT_PAGE_SIZE = 25;
    private const int MAX_PAGE_SIZE = 100;

    private function paginationFromRequest(Request $request): Pagination
    {
        $input = Input::from($request->query->all('pagination'));
        $pageNumber = $input->int('page');
        if (null === $pageNumber && $input->has('page')) {
            throw new \InvalidArgumentException('page number should be a valid integer');
        }
        $pageNumber ??= 1;

        $pageSize = $input->int('size');
        if (null === $pageSize && $input->has('size')) {
            throw new \InvalidArgumentException('page size should be a valid integer');
        }
        $pageSize ??= self::DEFAULT_PAGE_SIZE;

        if ($pageSize > self::MAX_PAGE_SIZE) {
            throw new \InvalidArgumentException("page size ($pageSize) should not exceed ".self::MAX_PAGE_SIZE);
        }

        return Pagination::fromPageNumberAndSize(
            pageNumber: $pageNumber,
            pageSize: $pageSize,
        );
    }
}
