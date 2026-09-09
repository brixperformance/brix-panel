<?php

declare(strict_types=1);

require_once __DIR__ . '/../Execute.php';

final class MasterArticleView
{
    private Execute $exec;

    public function __construct(array $config)
    {
        $this->exec = new Execute($config);
    }

    public function countArticles(string $search = ''): array
    {
        $sql = 'SELECT COUNT(*) FROM ms_article_head WHERE 1=1';
        $params = [];

        if ($search !== '') {
            $sql .= ' AND (mah_title_en LIKE ? OR mah_id LIKE ? OR mah_slug LIKE ?)';
            $like = '%' . $search . '%';
            $params = [$like, $like, $like];
        }

        return $this->exec->executeSelect($sql, $params, 'one');
    }

    public function getArticles(string $search = '', int $offset = 0, int $limit = 10): array
    {
        $sql = '
            SELECT
                mah.mah_id AS msa_code,
                mah.mah_title_en AS msa_title,
                mah.mah_excerpt_en AS msa_subtitle,
                mah.mah_slug AS msa_slug,
                mag.mag_slug AS msa_category,
                DATE(mah.mah_publish_date) AS msa_date,
                COALESCE(mah.mah_view_count, 0) AS msa_views,
                mah.mah_status AS msa_flag,
                mah.mah_meta_description_en AS msa_meta_description
            FROM ms_article_head AS mah
            JOIN ms_article_group AS mag ON mag.mag_id = mah.mah_mag_id
            WHERE 1=1
        ';
        $params = [];

        if ($search !== '') {
            $sql .= ' AND (mah.mah_title_en LIKE ? OR mah.mah_id LIKE ? OR mah.mah_slug LIKE ?)';
            $like = '%' . $search . '%';
            $params = [$like, $like, $like];
        }

        $sql .= ' ORDER BY mah.mah_publish_date DESC, mah.mah_id DESC LIMIT ' . max(0, $offset) . ', ' . max(1, $limit);

        return $this->exec->executeSelect($sql, $params, 'all');
    }
}
