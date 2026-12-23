<?php

declare(strict_types=1);

require_once __DIR__ . '/../Execute.php';

final class MasterArticleStore
{
    private Execute $exec;

    public function __construct(array $config)
    {
        $this->exec = new Execute($config);
    }

    public function maxCode(string $prefix): array
    {
        return $this->exec->executeSelect(
            'SELECT MAX(CAST(SUBSTRING(mah_id, 3) AS UNSIGNED)) AS mx FROM ms_article_head WHERE mah_id LIKE ?',
            [$prefix . '%'],
            'row'
        );
    }

    public function maxOrdinal(): array
    {
        return $this->exec->executeSelect(
            'SELECT COALESCE(MAX(CAST(mah_legacy_ordinal AS UNSIGNED)), 0) AS maxo FROM ms_article_head',
            [],
            'row'
        );
    }

    public function findCode(string $msaCode): array
    {
        return $this->exec->executeSelect(
            'SELECT 1 FROM ms_article_head WHERE mah_id = ? LIMIT 1',
            [$msaCode],
            'row'
        );
    }

    public function findSlug(string $msaSlug): array
    {
        return $this->exec->executeSelect(
            'SELECT 1 FROM ms_article_head WHERE mah_slug = ? LIMIT 1',
            [$msaSlug],
            'row'
        );
    }

    public function findOtherSlug(string $slug, string $msaCode): array
    {
        return $this->exec->executeSelect(
            'SELECT 1 FROM ms_article_head WHERE mah_slug = ? AND mah_id <> ? LIMIT 1',
            [$slug, $msaCode],
            'row'
        );
    }

    public function insert(string $msaCode, array $params, array $blocks): array
    {
        $queries = [];
        $queries[] = [
            'sql' => '
                INSERT INTO ms_article_head
                (
                    mah_id,
                    mah_slug,
                    mah_title_en,
                    mah_title_id,
                    mah_mag_id,
                    mah_excerpt_en,
                    mah_excerpt_id,
                    mah_meta_description_en,
                    mah_meta_description_id,
                    mah_image,
                    mah_image_alt_en,
                    mah_image_alt_id,
                    mah_legacy_ordinal,
                    mah_view_count,
                    mah_status,
                    mah_is_must,
                    mah_publish_date,
                    mah_create_date,
                    mah_update_date
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, NOW(), NOW())
            ',
            'params' => $params,
        ];

        $this->appendBlockQueries($queries, $msaCode, $blocks);

        return $this->exec->executeTransaction($queries);
    }

    public function update(string $msaCode, array $params, array $blocks): array
    {
        $queries = [
            [
                'sql' => '
                    UPDATE ms_article_head
                    SET
                        mah_slug = ?,
                        mah_title_en = ?,
                        mah_title_id = ?,
                        mah_mag_id = ?,
                        mah_excerpt_en = ?,
                        mah_excerpt_id = ?,
                        mah_meta_description_en = ?,
                        mah_meta_description_id = ?,
                        mah_image = ?,
                        mah_image_alt_en = ?,
                        mah_image_alt_id = ?,
                        mah_status = ?,
                        mah_is_must = ?,
                        mah_publish_date = ?,
                        mah_update_date = NOW()
                    WHERE mah_id = ?
                    LIMIT 1
                ',
                'params' => $params,
            ],
            ['sql' => 'DELETE FROM ms_article_block_detail WHERE mabd_mah_id=?', 'params' => [$msaCode]],
            ['sql' => 'DELETE FROM ms_article_block_head WHERE mabh_mah_id=?', 'params' => [$msaCode]],
        ];
        $this->appendBlockQueries($queries, $msaCode, $blocks);

        return $this->exec->executeTransaction($queries);
    }

    private function appendBlockQueries(array &$queries, string $code, array $blocks): void
    {
        foreach ($blocks as $index => $block) {
            $order = $index + 1;
            $queries[] = [
                'sql' => "
                    INSERT INTO ms_article_block_head (
                        mabh_mah_id, mabh_sort_order, mabh_mabt_code, mabh_status, mabh_create_date, mabh_update_date
                    ) VALUES (?, ?, ?, 'Y', NOW(), NOW())
                ",
                'params' => [$code, $order, $block['type']],
            ];
            foreach ($block['details'] as $position => $detail) {
                $image = $detail['image'] ?? [];
                $text = $detail['text'] ?? [];
                $queries[] = [
                    'sql' => "
                        INSERT INTO ms_article_block_detail (
                            mabd_mah_id, mabd_mabh_sort, mabd_sort_order, mabd_role, mabd_group_order,
                            mabd_content_en, mabd_content_id, mabd_image, mabd_aspect_ratio,
                            mabd_alt_en, mabd_alt_id, mabd_link_url, mabd_create_date, mabd_update_date
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                    ",
                    'params' => [
                        $code, $order, $position + 1, $detail['role'], $detail['group'] ?? null,
                        $text['en'] ?? null, ($text['id'] ?? '') === '' ? null : $text['id'],
                        $image['file'] ?? null, $image['ratio'] ?? null, $image['alt']['en'] ?? null,
                        ($image['alt']['id'] ?? '') === '' ? null : $image['alt']['id'], $detail['url'] ?? null,
                    ],
                ];
            }
        }
    }

    public function getById(int $id): ?array
    {
        $result = $this->exec->executeSelect(
            'SELECT * FROM ms_articles WHERE id = ? LIMIT 1',
            [$id],
            'row'
        );

        return is_array($result['data'] ?? null) ? $result['data'] : null;
    }

    public function getByCode(string $code): ?array
    {
        $result = $this->exec->executeSelect(
            "
                SELECT
                    mah_id AS msa_code,
                    mah_title_en AS msa_title,
                    CASE WHEN mah_title_id = mah_title_en THEN '' ELSE mah_title_id END AS msa_title_id,
                    mah_excerpt_en AS msa_subtitle,
                    mah_excerpt_id AS msa_subtitle_id,
                    mah_slug AS msa_slug,
                    CASE mah_mag_id WHEN 'S' THEN 'street-series' WHEN 'C' THEN 'competition-series' WHEN 'E' THEN 'event' END AS msa_category,
                    mah_publish_date AS msa_publish_at,
                    mah_status AS msa_flag,
                    mah_is_must AS msa_is_must,
                    DATE(mah_publish_date) AS msa_date,
                    mah_meta_description_en AS msa_meta_description,
                    mah_meta_description_id AS msa_meta_description_id,
                    mah_legacy_ordinal AS msa_ordinal,
                    mah_image AS msa_image_header,
                    mah_image_alt_en AS msa_image_header_alt,
                    mah_image_alt_id AS msa_image_header_alt_id
                FROM ms_article_head
                WHERE mah_id = ?
                LIMIT 1
            ",
            [$code],
            'row'
        );

        return is_array($result['data'] ?? null) ? $result['data'] : null;
    }

    public function getBlocksByCode(string $code): array
    {
        $result = $this->exec->executeSelect(
            '
                SELECT
                    h.mabh_sort_order,
                    h.mabh_mabt_code,
                    d.*
                FROM ms_article_block_head h
                LEFT JOIN ms_article_block_detail d ON d.mabd_mah_id = h.mabh_mah_id AND d.mabd_mabh_sort = h.mabh_sort_order
                WHERE h.mabh_mah_id = ?
                ORDER BY h.mabh_sort_order, d.mabd_sort_order
            ',
            [$code],
            'all'
        );
        if (empty($result['status'])) {
            throw new UnexpectedValueException('Could not load article content.');
        }
        $rows = $result['data'];
        $blocks = [];
        foreach ($rows as $row) {
            $order = (int) ($row['mabh_sort_order'] ?? 0);
            $type = (string) ($row['mabh_mabt_code'] ?? '');
            $blocks[$order] ??= ['msab_id' => 'block-' . $order, 'msab_order' => $order, 'msab_type' => $type, 'details' => []];
            if (($row['mabd_sort_order'] ?? null) !== null) {
                $blocks[$order]['details'][] = $row;
            }
        }
        return array_values($blocks);
    }

}
