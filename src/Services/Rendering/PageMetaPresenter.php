<?php

declare(strict_types=1);

namespace Roombook\Services\Rendering;

final class PageMetaPresenter
{
    /**
     * @return array{page: int, per_page: int, total: int}
     */
    public function present(int $page, int $perPage, int $total): array
    {
        return ['page' => $page, 'per_page' => $perPage, 'total' => $total];
    }
}
