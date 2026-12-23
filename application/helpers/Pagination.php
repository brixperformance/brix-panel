<?php

declare(strict_types=1);

function build_pagination_links(int $page, int $totalPages): array
{
    $page = max(1, $page);
    $totalPages = max(1, $totalPages);

    $pagination = [];
    $pagination[] = [
        'label' => '<<',
        'page' => max(1, $page - 1),
        'active' => false,
        'disabled' => $page === 1,
    ];

    if ($totalPages <= 3) {
        for ($i = 1; $i <= $totalPages; $i++) {
            $pagination[] = [
                'label' => (string) $i,
                'page' => $i,
                'active' => $i === $page,
                'disabled' => false,
            ];
        }
    } elseif ($page <= 2) {
        for ($i = 1; $i <= 3; $i++) {
            $pagination[] = [
                'label' => (string) $i,
                'page' => $i,
                'active' => $i === $page,
                'disabled' => false,
            ];
        }
        $pagination[] = ['label' => '...', 'page' => null, 'active' => false, 'disabled' => false];
    } elseif ($page >= $totalPages - 1) {
        $pagination[] = ['label' => '...', 'page' => null, 'active' => false, 'disabled' => false];
        for ($i = $totalPages - 2; $i <= $totalPages; $i++) {
            $pagination[] = [
                'label' => (string) $i,
                'page' => $i,
                'active' => $i === $page,
                'disabled' => false,
            ];
        }
    } else {
        $pagination[] = ['label' => '...', 'page' => null, 'active' => false, 'disabled' => false];
        $pagination[] = ['label' => (string) ($page - 1), 'page' => $page - 1, 'active' => false, 'disabled' => false];
        $pagination[] = ['label' => (string) $page, 'page' => $page, 'active' => true, 'disabled' => false];
        $pagination[] = ['label' => (string) ($page + 1), 'page' => $page + 1, 'active' => false, 'disabled' => false];
        $pagination[] = ['label' => '...', 'page' => null, 'active' => false, 'disabled' => false];
    }

    $pagination[] = [
        'label' => '>>',
        'page' => min($totalPages, $page + 1),
        'active' => false,
        'disabled' => $page === $totalPages,
    ];

    return $pagination;
}

function panel_page_size(): int
{
    $value = filter_var($_GET['per_page'] ?? 10, FILTER_VALIDATE_INT);
    return in_array($value, [10, 25, 50, 100, 500], true) ? $value : 10;
}

function panel_pager(int $total, int $page, string $key = 'page'): string
{
    $params = $_GET;
    unset($params['modal'], $params['message'], $params['error'], $params['success'], $params['event_path'], $params['event_group']);
    $url = '?' . http_build_query($params);
    return sprintf(
        '<div data-iu-pager data-total="%d" data-page="%d" data-size="%d" data-page-key="%s" data-url="%s"></div>',
        $total, $page, panel_page_size(), htmlspecialchars($key, ENT_QUOTES), htmlspecialchars($url, ENT_QUOTES)
    );
}
