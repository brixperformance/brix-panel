<?php

declare(strict_types=1);

require_once __DIR__ . '/../Execute.php';
require_once dirname(__DIR__, 2) . '/configs/article_media.php';

final class MasterArticleWriter
{
    private Execute $exec;
    private array $mediaConfig;

    public function __construct(array $config)
    {
        $this->exec = new Execute($config);
        $this->mediaConfig = get_article_media_config();
    }

    private function sval(array $data, string $key, string $default = ''): string
    {
        return isset($data[$key]) ? trim((string) $data[$key]) : $default;
    }

    private function extOf(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    private function sanitizeFilename(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? '';
        $name = preg_replace('/-+/', '-', $name) ?? $name;
        return strtolower(trim($name, '-._'));
    }

    private function slugify(string $text): string
    {
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }

        $text = preg_replace('/[^A-Za-z0-9\s-]/', '', $text) ?? '';
        $text = strtolower(trim($text));
        $text = preg_replace('/[\s-]+/', '-', $text) ?? $text;

        return trim($text, '-');
    }

    private function categoryMap(): array
    {
        return [
            'street-series' => 'SS',
            'competition-series' => 'CS',
            'event' => 'EV',
        ];
    }

    private function uploadRootForOrdinal(int $ordinal): string
    {
        return rtrim((string) $this->mediaConfig['root'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . article_media_directory_name($ordinal);
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        if (!@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Gagal membuat folder upload article: ' . $directory);
        }
    }

    private function storeUploadedFile(string $tmpFile, string $targetPath): bool
    {
        return @move_uploaded_file($tmpFile, $targetPath) || @rename($tmpFile, $targetPath);
    }

    private function saveUploadedImage(string $tmpFile, string $originalName, string $targetDir, string $prefix = 'image'): string
    {
        $extension = $this->extOf($originalName);
        $allowed = $this->mediaConfig['allowed_extensions'] ?? [];

        if (!in_array($extension, $allowed, true)) {
            throw new RuntimeException('Tipe file tidak didukung: ' . $originalName);
        }

        $cleanName = $this->sanitizeFilename($originalName);
        if ($cleanName === '') {
            $cleanName = $prefix . '-' . uniqid('', true) . '.' . $extension;
        }

        $this->ensureDirectory($targetDir);
        $destination = $targetDir . DIRECTORY_SEPARATOR . $cleanName;

        if (!$this->storeUploadedFile($tmpFile, $destination)) {
            throw new RuntimeException('Gagal menyimpan file upload: ' . $originalName);
        }

        return basename($destination);
    }

    private function saveBinaryImage(string $contents, string $originalName, string $targetDir, string $prefix = 'image'): string
    {
        $extension = $this->extOf($originalName);
        $allowed = $this->mediaConfig['allowed_extensions'] ?? [];

        if (!in_array($extension, $allowed, true)) {
            throw new RuntimeException('Tipe file tidak didukung: ' . $originalName);
        }

        $cleanName = $this->sanitizeFilename($originalName);
        if ($cleanName === '') {
            $cleanName = $prefix . '-' . uniqid('', true) . '.' . $extension;
        }

        $this->ensureDirectory($targetDir);
        $destination = $targetDir . DIRECTORY_SEPARATOR . $cleanName;

        if (@file_put_contents($destination, $contents) === false) {
            throw new RuntimeException('Gagal menyimpan file ZIP: ' . $originalName);
        }

        return basename($destination);
    }

    public function nextCodeResponse(string $category): array
    {
        $map = $this->categoryMap();
        if (!isset($map[$category])) {
            return ['ok' => false, 'message' => 'unknown category'];
        }

        $prefix = $map[$category];
        $result = $this->exec->executeSelect(
            'SELECT MAX(CAST(SUBSTRING(mah_id, 3) AS UNSIGNED)) AS mx FROM ms_article_head WHERE mah_id LIKE ?',
            [$prefix . '%'],
            'row'
        );

        if (empty($result['status'])) {
            return ['ok' => false, 'message' => (string) ($result['message'] ?? 'Failed to generate code')];
        }

        $max = (int) (($result['data']['mx'] ?? 0) ?: 0);
        return ['ok' => true, 'code' => $prefix . ($max + 1)];
    }

    public function createFromPost(array $post, array $files): array
    {
        $old = [
            'msa_code' => '',
            'msa_title' => '',
            'msa_title_id' => '',
            'msa_subtitle' => '',
            'msa_subtitle_id' => '',
            'msa_slug' => '',
            'msa_category' => '',
            'msa_date' => date('Y-m-d'),
            'msa_meta_description' => '',
            'msa_meta_description_id' => '',
            'head_header_alt' => '',
            'head_header_alt_id' => '',
        ];

        $msaCode = $old['msa_code'] = strtoupper($this->sval($post, 'msa_code'));
        $msaTitle = $old['msa_title'] = $this->sval($post, 'msa_title');
        $msaTitleId = $old['msa_title_id'] = $this->sval($post, 'msa_title_id');
        $msaSubtitle = $old['msa_subtitle'] = $this->sval($post, 'msa_subtitle');
        $msaSubtitleId = $old['msa_subtitle_id'] = $this->sval($post, 'msa_subtitle_id');
        $msaSlug = $old['msa_slug'] = strtolower($this->sval($post, 'msa_slug'));
        $msaCategory = $old['msa_category'] = $this->sval($post, 'msa_category');
        $msaDate = $old['msa_date'] = $this->sval($post, 'msa_date', date('Y-m-d'));
        $msaMetaDescription = $old['msa_meta_description'] = $this->sval($post, 'msa_meta_description');
        $msaMetaDescriptionId = $old['msa_meta_description_id'] = $this->sval($post, 'msa_meta_description_id');
        $headerAlt = $old['head_header_alt'] = $this->sval($post, 'head_header_alt');
        $headerAltId = $old['head_header_alt_id'] = $this->sval($post, 'head_header_alt_id');
        $blocks = is_array($post['blocks'] ?? null) ? $post['blocks'] : [];

        if ($msaSlug !== '') {
            $msaSlug = $this->slugify($msaSlug);
            $old['msa_slug'] = $msaSlug;
        } elseif ($msaTitle !== '') {
            $msaSlug = $this->slugify($msaTitle);
            $old['msa_slug'] = $msaSlug;
        }

        $map = $this->categoryMap();
        if (isset($map[$msaCategory])) {
            $nextCode = $this->nextCodeResponse($msaCategory);
            if (!empty($nextCode['ok'])) {
                $msaCode = strtoupper((string) ($nextCode['code'] ?? $msaCode));
                $old['msa_code'] = $msaCode;
            }
        }

        $errors = [];
        if ($msaCode === '') {
            $errors[] = 'Article code wajib ada.';
        }
        if ($msaTitle === '') {
            $errors[] = 'Title wajib diisi.';
        }
        if ($msaCategory === '' || !isset($map[$msaCategory])) {
            $errors[] = 'Category wajib dipilih.';
        }
        if ($msaSlug === '') {
            $errors[] = 'Slug wajib diisi.';
        }
        if ($msaMetaDescription === '') {
            $errors[] = 'Meta description wajib diisi.';
        }
        if ($msaSlug !== '' && !preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $msaSlug)) {
            $errors[] = 'Slug harus menggunakan format kebab-case.';
        }
        if ($msaDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $msaDate)) {
            $errors[] = 'Tanggal article harus format YYYY-MM-DD.';
        }

        $ordinalResult = $this->exec->executeSelect(
            'SELECT COALESCE(MAX(CAST(mah_legacy_ordinal AS UNSIGNED)), 0) AS maxo FROM ms_article_head',
            [],
            'row'
        );
        if (empty($ordinalResult['status'])) {
            return [
                'ok' => false,
                'message' => (string) ($ordinalResult['message'] ?? 'Database article belum bisa diakses.'),
                'old' => $old,
            ];
        }

        $requestedOrdinal = (int) $this->sval($post, 'asset_ordinal');
        $msaOrdinal = $requestedOrdinal > 0 ? $requestedOrdinal : (int) (($ordinalResult['data']['maxo'] ?? 0) ?: 0) + 1;
        $targetDir = $this->uploadRootForOrdinal($msaOrdinal);
        $validRemoteFolder = article_media_uses_remote_storage() && $requestedOrdinal > 0
            && article_media_remote_command('test -d ' . escapeshellarg(article_media_remote_path($requestedOrdinal)));
        if ($requestedOrdinal <= 0 || (!is_dir($targetDir) && !$validRemoteFolder)) {
            $errors[] = 'Pilih folder asset VPS yang valid.';
        }

        if ($errors === []) {
            $duplicateCode = $this->exec->executeSelect(
                'SELECT 1 FROM ms_article_head WHERE mah_id = ? LIMIT 1',
                [$msaCode],
                'row'
            );
            if (!empty($duplicateCode['data'])) {
                $errors[] = "Article code '{$msaCode}' sudah ada.";
            }

            $duplicateSlug = $this->exec->executeSelect(
                'SELECT 1 FROM ms_article_head WHERE mah_slug = ? LIMIT 1',
                [$msaSlug],
                'row'
            );
            if (!empty($duplicateSlug['data'])) {
                $errors[] = "Slug '{$msaSlug}' sudah ada.";
            }
        }

        $headerImage = null;
        $existingHeader = basename($this->sval($post, 'head_header_existing'));
        $sourceOrdinal = (int) $this->sval($post, 'head_header_source_ordinal');
        $sourceDir = $this->uploadRootForOrdinal($sourceOrdinal > 0 ? $sourceOrdinal : $msaOrdinal);
        $sourceFile = $sourceDir . DIRECTORY_SEPARATOR . $existingHeader;
        if ($existingHeader !== '' && article_media_uses_remote_storage()
            && article_media_remote_command('test -f ' . escapeshellarg(article_media_remote_path($sourceOrdinal > 0 ? $sourceOrdinal : $msaOrdinal, $existingHeader)))) {
            $headerImage = ['filename' => $existingHeader, 'alt' => $headerAlt];
        } elseif ($existingHeader !== '' && is_file($sourceFile)) {
            $this->ensureDirectory($targetDir);
            $targetFile = $targetDir . DIRECTORY_SEPARATOR . $existingHeader;
            if ($sourceFile !== $targetFile && !is_file($targetFile) && !@copy($sourceFile, $targetFile)) {
                $errors[] = 'Gagal menyalin header image ke folder article.';
            } else {
                $headerImage = ['filename' => $existingHeader, 'alt' => $headerAlt];
            }
        }
        if (isset($files['head_header_file']) && is_uploaded_file((string) ($files['head_header_file']['tmp_name'] ?? ''))) {
            try {
                $headerFilename = $this->saveUploadedImage(
                    (string) $files['head_header_file']['tmp_name'],
                    (string) $files['head_header_file']['name'],
                    $targetDir,
                    'header'
                );
                $headerImage = ['filename' => $headerFilename, 'alt' => $headerAlt];
            } catch (RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        if ($headerImage === null) {
            $errors[] = 'Pilih header image dari folder VPS.';
        }

        if ($errors !== []) {
            $old['asset_ordinal'] = (string) $requestedOrdinal;
            $old['head_header_existing'] = $existingHeader;
            return ['ok' => false, 'message' => implode(' ', $errors), 'old' => $old, 'blocks' => $blocks];
        }

        $perBlockImported = [];
        foreach ($files as $key => $bag) {
            if (!preg_match('/^files_block_([a-zA-Z0-9_-]+)$/', (string) $key, $matches)) {
                continue;
            }

            $tempId = $matches[1];
            if (!is_array($bag['name'] ?? null)) {
                continue;
            }

            $perBlockImported[$tempId] = $perBlockImported[$tempId] ?? [];
            $count = count($bag['name']);

            for ($i = 0; $i < $count; $i++) {
                $errorCode = $bag['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                if ($errorCode === UPLOAD_ERR_NO_FILE || $errorCode !== UPLOAD_ERR_OK) {
                    continue;
                }

                $originalName = (string) ($bag['name'][$i] ?? '');
                $tmpName = (string) ($bag['tmp_name'][$i] ?? '');
                $extension = $this->extOf($originalName);

                try {
                    if ($extension === 'zip' && class_exists('ZipArchive')) {
                        $zip = new ZipArchive();
                        if ($zip->open($tmpName) === true) {
                            for ($z = 0; $z < $zip->numFiles; $z++) {
                                $entry = (string) $zip->getNameIndex($z);
                                if (str_ends_with($entry, '/')) {
                                    continue;
                                }

                                $entryExtension = $this->extOf($entry);
                                if (!in_array($entryExtension, $this->mediaConfig['allowed_extensions'], true)) {
                                    continue;
                                }

                                $contents = $zip->getFromIndex($z);
                                if (!is_string($contents)) {
                                    continue;
                                }

                                $perBlockImported[$tempId][] = $this->saveBinaryImage(
                                    $contents,
                                    basename($entry),
                                    $targetDir,
                                    'body'
                                );
                            }
                            $zip->close();
                        }

                        continue;
                    }

                    $perBlockImported[$tempId][] = $this->saveUploadedImage($tmpName, $originalName, $targetDir, 'body');
                } catch (RuntimeException) {
                    continue;
                }
            }
        }

        $queries = [];
        $queries[] = [
            'sql' => 'INSERT INTO ms_article_head
                (mah_id, mah_slug, mah_title_en, mah_title_id, mah_mag_id, mah_excerpt_en, mah_excerpt_id,
                 mah_meta_description_en, mah_meta_description_id, mah_image, mah_image_alt_en, mah_image_alt_id,
                 mah_legacy_ordinal, mah_view_count, mah_status, mah_is_must, mah_publish_date, mah_create_date, mah_update_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, \'Y\', \'N\', ?, NOW(), NOW())',
            'params' => [
                $msaCode, $msaSlug, $msaTitle, $msaTitleId !== '' ? $msaTitleId : $msaTitle,
                ['competition-series' => 'C', 'street-series' => 'S', 'event' => 'E'][$msaCategory], $msaSubtitle, $msaSubtitleId ?: null,
                $msaMetaDescription, $msaMetaDescriptionId ?: null,
                $headerImage['filename'], $headerImage['alt'] ?? '', $headerAltId ?: null, (string) $msaOrdinal,
                $msaDate . ' 00:00:00',
            ],
        ];

        foreach ($blocks as $tempId => $block) {
            if (!is_array($block)) continue;
            $type = (string) ($block['type'] ?? '');
            $order = (int) ($block['order'] ?? 0);
            if ($type === '' || $order <= 0) continue;
            $queries[] = [
                'sql' => 'INSERT INTO ms_article_block_head (mabh_mah_id, mabh_sort_order, mabh_mabt_code, mabh_status, mabh_create_date, mabh_update_date) VALUES (?, ?, ?, \'Y\', NOW(), NOW())',
                'params' => [$msaCode, $order, $type],
            ];
            $detailOrder = 1;
            $imageIndex = 0;
            foreach (str_split($type) as $part) {
                if ($part === 'T' || $part === 'H') {
                    $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_content_id,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'content\',?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$this->sval($block,'content'),$this->sval($block,'content_id') ?: null]];
                } elseif ($part === 'I') {
                    $filename = basename($this->sval($post, "block_{$tempId}_img_{$imageIndex}_existing"));
                    if ($filename !== '') $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_image,mabd_alt_en,mabd_alt_id,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'content\',?,?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$filename,$this->sval($post,"block_{$tempId}_img_{$imageIndex}_alt"),$this->sval($post,"block_{$tempId}_img_{$imageIndex}_alt_id") ?: null]];
                    $imageIndex++;
                }
            }
            $content = is_array($block['content'] ?? null) ? $block['content'] : [];
            if ($type === 'C') {
                foreach ([['heading', $this->sval($content, 'head'), $this->sval($content, 'head_id')], ['body', $this->sval($content, 'body'), $this->sval($content, 'body_id')]] as [$role, $value, $valueId]) {
                    if ($value !== '') $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_content_id,mabd_create_date,mabd_update_date) VALUES (?,?,?,?,?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$role,$value,$valueId ?: null]];
                }
                foreach ((array) ($content['links'] ?? []) as $link) {
                    if (!is_array($link) || trim((string) ($link['url'] ?? '')) === '') continue;
                    $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_content_id,mabd_link_url,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'link\',?,?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,trim((string) ($link['label'] ?? '')),trim((string) ($link['label_id'] ?? '')) ?: null,trim((string) $link['url'])]];
                }
            } elseif ($type === 'L' || $type === 'LG') {
                $head = $this->sval($content, 'head');
                if ($head !== '') $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'heading\',?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$head]];
                foreach ((array) ($content['items'] ?? []) as $groupOrder => $item) {
                    if ($type === 'LG' && is_array($item)) {
                        foreach ([['item_title', trim((string) ($item['title'] ?? ''))], ['item_body', trim((string) ($item['body'] ?? ''))]] as [$role, $value]) {
                            if ($value !== '') $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_group_order,mabd_content_en,mabd_create_date,mabd_update_date) VALUES (?,?,?,?,?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$role,$groupOrder + 1,$value]];
                        }
                    } elseif (trim((string) $item) !== '') {
                        $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'item\',?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,trim((string) $item)]];
                    }
                }
            }
        }

        $transaction = $this->exec->executeTransaction($queries);
        if (empty($transaction['status'])) {
            return [
                'ok' => false,
                'message' => (string) ($transaction['message'] ?? 'Gagal menyimpan article.'),
                'old' => $old,
            ];
        }

        return [
            'ok' => true,
            'message' => "Article '{$msaTitle}' berhasil dibuat.",
            'old' => [
                'msa_code' => '',
                'msa_title' => '',
                'msa_subtitle' => '',
                'msa_slug' => '',
                'msa_category' => '',
                'msa_date' => date('Y-m-d'),
                'msa_meta_description' => '',
                'head_header_alt' => '',
            ],
            'code' => $msaCode,
        ];
    }

    public function updateFromPost(string $msaCode, array $post, array $files): array
    {
        return $this->updateActiveArticle($msaCode, $post);
    }

    private function updateActiveArticle(string $msaCode, array $post): array
    {
        $current = $this->getByCode($msaCode);
        if ($current === null) {
            return ['ok' => false, 'errors' => ['Article tidak ditemukan.']];
        }

        $title = $this->sval($post, 'msa_title');
        $titleId = $this->sval($post, 'msa_title_id');
        $subtitle = $this->sval($post, 'msa_subtitle');
        $subtitleId = $this->sval($post, 'msa_subtitle_id');
        $slug = strtolower($this->sval($post, 'msa_slug'));
        $category = $this->sval($post, 'msa_category');
        $date = $this->sval($post, 'msa_date', date('Y-m-d'));
        $metaDescription = $this->sval($post, 'msa_meta_description');
        $metaDescriptionId = $this->sval($post, 'msa_meta_description_id');
        $headerAlt = $this->sval($post, 'head_header_alt');
        $headerAltId = $this->sval($post, 'head_header_alt_id');

        if ($slug !== '') {
            $slug = $this->slugify($slug);
        }

        $errors = [];
        if ($title === '') {
            $errors[] = 'Title wajib diisi.';
        }
        if ($slug === '') {
            $errors[] = 'Slug wajib diisi.';
        }
        if (!isset($this->categoryMap()[$category])) {
            $errors[] = 'Category wajib dipilih.';
        }
        if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $errors[] = 'Tanggal article harus format YYYY-MM-DD.';
        }
        if ($metaDescription === '') {
            $errors[] = 'Meta description wajib diisi.';
        }

        if ($errors === []) {
            $duplicate = $this->exec->executeSelect(
                'SELECT 1 FROM ms_article_head WHERE mah_slug = ? AND mah_id <> ? LIMIT 1',
                [$slug, $msaCode],
                'row'
            );
            if (!empty($duplicate['data'])) {
                $errors[] = "Slug '{$slug}' sudah dipakai article lain.";
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }
        $group = ['street-series' => 'S', 'competition-series' => 'C', 'event' => 'E'][$category];
        $headerFilename = basename($this->sval($post, 'head_header_existing', (string) ($current['msa_image_header'] ?? '')));
        if ($headerFilename === '') $headerFilename = (string) ($current['msa_image_header'] ?? '');
        $queries = [
            ['sql' => 'UPDATE ms_article_head SET mah_slug=?, mah_title_en=?, mah_title_id=?, mah_mag_id=?, mah_excerpt_en=?, mah_excerpt_id=?, mah_meta_description_en=?, mah_meta_description_id=?, mah_image=?, mah_image_alt_en=?, mah_image_alt_id=?, mah_publish_date=?, mah_update_date=NOW() WHERE mah_id=? LIMIT 1', 'params' => [$slug,$title,$titleId !== '' ? $titleId : $title,$group,$subtitle,$subtitleId ?: null,$metaDescription,$metaDescriptionId ?: null,$headerFilename,$headerAlt,$headerAltId ?: null,$date . ' 00:00:00',$msaCode]],
            ['sql' => 'DELETE FROM ms_article_block_detail WHERE mabd_mah_id=?', 'params' => [$msaCode]],
            ['sql' => 'DELETE FROM ms_article_block_head WHERE mabh_mah_id=?', 'params' => [$msaCode]],
        ];
        $postedBlocks = is_array($post['blocks'] ?? null) ? $post['blocks'] : [];
        foreach ($postedBlocks as $blockId => $block) {
            if (!is_array($block)) continue;
            $type = strtoupper((string) ($block['type'] ?? ''));
            $order = (int) ($block['order'] ?? 0);
            if ($type === '' || $order < 1) continue;
            $queries[] = ['sql' => 'INSERT INTO ms_article_block_head (mabh_mah_id,mabh_sort_order,mabh_mabt_code,mabh_status,mabh_create_date,mabh_update_date) VALUES (?,?,?,\'Y\',NOW(),NOW())', 'params' => [$msaCode,$order,$type]];
            $detailOrder = 1; $imageIndex = 0;
            foreach (str_split($type) as $part) {
                if ($part === 'T' || $part === 'H') {
                    $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_content_id,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'content\',?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$this->sval($block,'content'),$this->sval($block,'content_id') ?: null]];
                } elseif ($part === 'I') {
                    $filename = basename($this->sval($post,"block_{$blockId}_img_{$imageIndex}_existing"));
                    if ($filename !== '') $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_image,mabd_alt_en,mabd_alt_id,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'content\',?,?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$filename,$this->sval($post,"block_{$blockId}_img_{$imageIndex}_alt"),$this->sval($post,"block_{$blockId}_img_{$imageIndex}_alt_id") ?: null]];
                    $imageIndex++;
                }
            }
            $content = is_array($block['content'] ?? null) ? $block['content'] : [];
            if ($type === 'C') {
                foreach ([['heading', $this->sval($content, 'head'), $this->sval($content, 'head_id')], ['body', $this->sval($content, 'body'), $this->sval($content, 'body_id')]] as [$role, $value, $valueId]) {
                    if ($value !== '') $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_content_id,mabd_create_date,mabd_update_date) VALUES (?,?,?,?,?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$role,$value,$valueId ?: null]];
                }
                foreach ((array) ($content['links'] ?? []) as $link) {
                    if (!is_array($link) || trim((string) ($link['url'] ?? '')) === '') continue;
                    $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_content_id,mabd_link_url,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'link\',?,?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,trim((string) ($link['label'] ?? '')),trim((string) ($link['label_id'] ?? '')) ?: null,trim((string) $link['url'])]];
                }
            } elseif ($type === 'L' || $type === 'LG') {
                $head = $this->sval($content, 'head');
                if ($head !== '') $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'heading\',?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$head]];
                foreach ((array) ($content['items'] ?? []) as $groupOrder => $item) {
                    if ($type === 'LG' && is_array($item)) {
                        foreach ([['item_title', trim((string) ($item['title'] ?? ''))], ['item_body', trim((string) ($item['body'] ?? ''))]] as [$role, $value]) {
                            if ($value !== '') $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_group_order,mabd_content_en,mabd_create_date,mabd_update_date) VALUES (?,?,?,?,?,?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,$role,$groupOrder + 1,$value]];
                        }
                    } elseif (trim((string) $item) !== '') {
                        $queries[] = ['sql' => 'INSERT INTO ms_article_block_detail (mabd_mah_id,mabd_mabh_sort,mabd_sort_order,mabd_role,mabd_content_en,mabd_create_date,mabd_update_date) VALUES (?,?,?,\'item\',?,NOW(),NOW())', 'params' => [$msaCode,$order,$detailOrder++,trim((string) $item)]];
                    }
                }
            }
        }

        $transaction = $this->exec->executeTransaction($queries);
        if (empty($transaction['status'])) {
            return ['ok' => false, 'errors' => [(string) ($transaction['message'] ?? 'Gagal update article.')]];
        }

        return ['ok' => true];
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
            "SELECT mah_id AS msa_code, mah_title_en AS msa_title, CASE WHEN mah_title_id = mah_title_en THEN '' ELSE mah_title_id END AS msa_title_id, mah_excerpt_en AS msa_subtitle, mah_excerpt_id AS msa_subtitle_id,
                    mah_slug AS msa_slug,
                    CASE mah_mag_id WHEN 'S' THEN 'street-series' WHEN 'C' THEN 'competition-series' WHEN 'E' THEN 'event' END AS msa_category,
                    DATE(mah_publish_date) AS msa_date, mah_meta_description_en AS msa_meta_description, mah_meta_description_id AS msa_meta_description_id,
                    mah_legacy_ordinal AS msa_ordinal, mah_image AS msa_image_header,
                    mah_image_alt_en AS msa_image_header_alt, mah_image_alt_id AS msa_image_header_alt_id
               FROM ms_article_head WHERE mah_id = ? LIMIT 1",
            [$code],
            'row'
        );

        return is_array($result['data'] ?? null) ? $result['data'] : null;
    }

    public function getBlocksByCode(string $code): array
    {
        $result = $this->exec->executeSelect(
            'SELECT h.mabh_sort_order, h.mabh_mabt_code, d.*
               FROM ms_article_block_head h
               LEFT JOIN ms_article_block_detail d ON d.mabd_mah_id = h.mabh_mah_id AND d.mabd_mabh_sort = h.mabh_sort_order
              WHERE h.mabh_mah_id = ? ORDER BY h.mabh_sort_order, d.mabd_sort_order',
            [$code],
            'all'
        );
        $rows = is_array($result['data'] ?? null) ? $result['data'] : [];
        $blocks = [];
        foreach ($rows as $row) {
            $order = (int) ($row['mabh_sort_order'] ?? 0);
            $type = (string) ($row['mabh_mabt_code'] ?? '');
            $blocks[$order] ??= ['msab_id' => 'block-' . $order, 'msab_order' => $order, 'msab_type' => $type, 'details' => []];
            if (($row['mabd_sort_order'] ?? null) !== null) $blocks[$order]['details'][] = $row;
        }
        return array_values($blocks);
    }

    public function toOldArray(array $row): array
    {
        return [
            'id' => (string) ($row['id'] ?? ''),
            'msa_code' => (string) ($row['msa_code'] ?? ''),
            'msa_title' => (string) ($row['msa_title'] ?? ''),
            'msa_title_id' => (string) ($row['msa_title_id'] ?? ''),
            'msa_subtitle' => (string) ($row['msa_subtitle'] ?? ''),
            'msa_subtitle_id' => (string) ($row['msa_subtitle_id'] ?? ''),
            'msa_slug' => (string) ($row['msa_slug'] ?? ''),
            'msa_category' => (string) ($row['msa_category'] ?? ''),
            'msa_date' => (string) ($row['msa_date'] ?? date('Y-m-d')),
            'msa_meta_description' => (string) ($row['msa_meta_description'] ?? ''),
            'msa_meta_description_id' => (string) ($row['msa_meta_description_id'] ?? ''),
            'asset_ordinal' => (string) ($row['msa_ordinal'] ?? ''),
            'head_header_existing' => (string) ($row['msa_image_header'] ?? ''),
            'head_header_alt' => (string) ($row['msa_image_header_alt'] ?? ''),
            'head_header_alt_id' => (string) ($row['msa_image_header_alt_id'] ?? ''),
            'head_header_url' => article_media_public_url((int) ($row['msa_ordinal'] ?? 0), (string) ($row['msa_image_header'] ?? '')),
        ];
    }
}
