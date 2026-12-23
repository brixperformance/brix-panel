<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/models/master-article/MasterArticleStore.php';
require_once __DIR__ . '/ArticleBlocks.php';
require_once dirname(__DIR__, 2) . '/configs/article_media.php';

final class MasterArticleWriter
{
    private MasterArticleStore $store;
    private array $mediaConfig;

    public function __construct(array $config)
    {
        $this->store = new MasterArticleStore($config);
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
        $result = $this->store->maxCode($prefix);

        if (empty($result['status'])) {
            return ['ok' => false, 'message' => (string) ($result['message'] ?? 'Failed to generate code')];
        }

        $max = (int) (($result['data']['mx'] ?? 0) ?: 0);
        return ['ok' => true, 'code' => $prefix . ($max + 1)];
    }

    private function publishing(array $post, array $current, string $date, array &$errors): array
    {
        $existing = substr((string) ($current['msa_publish_at'] ?? ''), 11, 8) ?: '00:00:00';
        $time = $this->sval($post, 'msa_time', substr($existing, 0, 5));
        $active = $this->sval($post, 'msa_flag', (string) ($current['msa_flag'] ?? 'Y'));
        $mustRead = $this->sval($post, 'msa_is_must', (string) ($current['msa_is_must'] ?? 'N'));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            $errors[] = 'Tanggal terbit tidak valid.';
        }
        if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
            $errors[] = 'Jam terbit harus menggunakan format HH:MM.';
        }
        if (!in_array($active, ['Y', 'N'], true) || !in_array($mustRead, ['Y', 'N'], true)) {
            $errors[] = 'Status artikel tidak valid.';
        }
        $unchanged = $date === ($current['msa_date'] ?? '') && $time === substr($existing, 0, 5);
        return [$active, $mustRead, $date . ' ' . ($unchanged ? $existing : $time . ':00')];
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
        try {
            $blocks = ArticleBlocks::decode($post['article_blocks'] ?? null);
        } catch (InvalidArgumentException $error) {
            return ['ok' => false, 'message' => $error->getMessage(), 'old' => $old];
        }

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
        [$active, $mustRead, $publishAt] = $this->publishing($post, [], $msaDate, $errors);
        $old['msa_flag'] = $active;
        $old['msa_is_must'] = $mustRead;
        $old['msa_time'] = substr($publishAt, 11, 5);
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

        $ordinalResult = $this->store->maxOrdinal();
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
            $duplicateCode = $this->store->findCode($msaCode);
            if (!empty($duplicateCode['data'])) {
                $errors[] = "Article code '{$msaCode}' sudah ada.";
            }

            $duplicateSlug = $this->store->findSlug($msaSlug);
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

        $params = [
            $msaCode, $msaSlug, $msaTitle, $msaTitleId !== '' ? $msaTitleId : $msaTitle,
            ['competition-series' => 'C', 'street-series' => 'S', 'event' => 'E'][$msaCategory], $msaSubtitle, $msaSubtitleId ?: null,
            $msaMetaDescription, $msaMetaDescriptionId ?: null,
            $headerImage['filename'], $headerImage['alt'] ?? '', $headerAltId ?: null, (string) $msaOrdinal,
            $active, $mustRead, $publishAt,
        ];

        $transaction = $this->store->insert($msaCode, $params, $this->blockRows($blocks));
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
        try {
            $blocks = ArticleBlocks::decode($post['article_blocks'] ?? null, false, $this->getBlocksByCode($msaCode));
        } catch (InvalidArgumentException | UnexpectedValueException $error) {
            return ['ok' => false, 'errors' => [$error->getMessage()]];
        }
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
        [$active, $mustRead, $publishAt] = $this->publishing($post, $current, $date, $errors);
        if ($title === '') {
            $errors[] = 'Title wajib diisi.';
        }
        if ($slug === '') {
            $errors[] = 'Slug wajib diisi.';
        }
        if (!isset($this->categoryMap()[$category])) {
            $errors[] = 'Category wajib dipilih.';
        }
        if ($metaDescription === '') {
            $errors[] = 'Meta description wajib diisi.';
        }

        if ($errors === []) {
            $duplicate = $this->store->findOtherSlug($slug, $msaCode);
            if (!empty($duplicate['data'])) {
                $errors[] = "Slug '{$slug}' sudah dipakai article lain.";
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }
        $group = ['street-series' => 'S', 'competition-series' => 'C', 'event' => 'E'][$category];
        $headerFilename = basename($this->sval($post, 'head_header_existing', (string) ($current['msa_image_header'] ?? '')));
        if ($headerFilename === '') {
            $headerFilename = (string) ($current['msa_image_header'] ?? '');
        }
        $params = [
            $slug, $title, $titleId !== '' ? $titleId : $title, $group, $subtitle, $subtitleId ?: null,
            $metaDescription, $metaDescriptionId ?: null, $headerFilename, $headerAlt, $headerAltId ?: null,
            $active, $mustRead, $publishAt, $msaCode,
        ];

        $transaction = $this->store->update($msaCode, $params, $this->blockRows($blocks));
        if (empty($transaction['status'])) {
            return ['ok' => false, 'errors' => [(string) ($transaction['message'] ?? 'Gagal update article.')]];
        }

        return ['ok' => true];
    }

    private function blockRows(array $blocks): array
    {
        return array_map(static fn(array $block): array => [
            'type' => $block['type'],
            'details' => ArticleBlocks::details($block),
        ], $blocks);
    }

    public function getById(int $id): ?array
    {
        return $this->store->getById($id);
    }

    public function getByCode(string $code): ?array
    {
        return $this->store->getByCode($code);
    }

    public function getBlocksByCode(string $code): array
    {
        return $this->store->getBlocksByCode($code);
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
            'msa_time' => substr((string) ($row['msa_publish_at'] ?? ''), 11, 5),
            'msa_flag' => (string) ($row['msa_flag'] ?? 'Y'),
            'msa_is_must' => (string) ($row['msa_is_must'] ?? 'N'),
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
