<?php

namespace App\Services;

use App\Admin\Config\ProductImportConfig;
use App\Admin\Strategy\ImportMappingStrategy;
use App\Admin\Strategy\ProductMappingStrategy;
use App\Core\Base\BaseService;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Throwable;

/**
 * Parse Google Sheets CSV export and map to structured data using mapping strategy.
 */
class GoogleSheetsService extends BaseService
{
    private const DEFAULT_MAX_FILE_SIZE = 10485760; // 10MB
    private const DEFAULT_MAX_ROWS = 10000;

    /**
     * @var array<string, mixed>
     */
    private array $config;

    /**
     * @var ImportMappingStrategy|null
     */
    private ?ImportMappingStrategy $mappingStrategy = null;

    /**
     * @var array<string, array<string, mixed>>
     */
    private static array $cache = [];

    /**
     * @param array<string, mixed> $config
     * @param ImportMappingStrategy|null $mappingStrategy Optional mapping strategy. If not provided, will use ProductMappingStrategy for backward compatibility.
     */
    public function __construct(array $config = [], ?ImportMappingStrategy $mappingStrategy = null)
    {
        $this->config = array_merge([
            'max_file_size' => self::DEFAULT_MAX_FILE_SIZE,
            'max_rows' => self::DEFAULT_MAX_ROWS,
        ], $config);

        $this->mappingStrategy = $mappingStrategy;
    }

    /**
     * Convert CSV response into mapped dataset using mapping strategy.
     *
     * @param string $csvContent CSV content from Google Sheets
     * @param string|null $sheetGid Optional sheet GID
     * @param string $postType Post type (for backward compatibility, strategy takes precedence)
     * @return array<string, mixed>|null
     */
    public function process(string $csvContent, ?string $sheetGid = null, string $postType = 'products'): ?array
    {
        try {
            $parsed = $this->parseCsv($csvContent, $sheetGid);
            if (!$parsed) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log(sprintf('[GoogleSheetsService] parseCsv returned null. Content length: %d, GID: %s', strlen($csvContent), $sheetGid ?? 'none'));
                }
                return null;
            }

            // Get or create mapping strategy
            $strategy = $this->getMappingStrategy($postType);
            if (!$strategy) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log(sprintf('[GoogleSheetsService] getMappingStrategy returned null for postType: %s', $postType));
                }
                return null;
            }

            $mapped = $this->mapData($parsed, $strategy);
            if (!$mapped) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log(sprintf('[GoogleSheetsService] mapData returned null. Parsed data rows: %d', count($parsed['data'] ?? [])));
                }
            }
            return $mapped;
        } catch (Throwable $exception) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf('[GoogleSheetsService] Exception in process: %s - %s', get_class($exception), $exception->getMessage()));
                error_log(sprintf('[GoogleSheetsService] Stack trace: %s', $exception->getTraceAsString()));
            }
            return null;
        }
    }

    /**
     * Convert Excel (xlsx) response into mapped dataset using mapping strategy.
     *
     * @param string $xlsxContent Binary Excel content from Google Sheets
     * @param string|null $sheetGid Optional sheet GID
     * @param string $postType Post type (for backward compatibility, strategy takes precedence)
     * @return array<string, mixed>|null
     */
    public function processExcel(string $xlsxContent, ?string $sheetGid = null, string $postType = 'products'): ?array
    {
        try {
            $parsed = $this->parseExcel($xlsxContent, $sheetGid);
            if (!$parsed) {
                return null;
            }

            // Get or create mapping strategy
            $strategy = $this->getMappingStrategy($postType);
            if (!$strategy) {
                return null;
            }

            return $this->mapData($parsed, $strategy);
        } catch (Throwable $exception) {
            return null;
        }
    }

    /**
     * Get mapping strategy, creating default if needed (backward compatibility).
     *
     * @param string $postType
     * @return ImportMappingStrategy|null
     */
    private function getMappingStrategy(string $postType): ?ImportMappingStrategy
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf('[GoogleSheetsService] getMappingStrategy called. postType: %s, mappingStrategy is null: %s', 
                $postType, 
                $this->mappingStrategy === null ? 'yes' : 'no'
            ));
            if ($this->mappingStrategy !== null) {
                error_log(sprintf('[GoogleSheetsService] mappingStrategy class: %s', get_class($this->mappingStrategy)));
            }
        }

        if ($this->mappingStrategy !== null) {
            return $this->mappingStrategy;
        }

        // Backward compatibility: use ProductMappingStrategy for 'products'
        if ($postType === 'products') {
            return new ProductMappingStrategy();
        }

        return null;
    }

    /**
     * Parse Excel (xlsx) file content.
     *
     * @param string $xlsxContent Binary Excel content
     * @param string|null $sheetGid Optional sheet GID (not used for Excel, but kept for API consistency)
     * @return array<string, mixed>|null
     */
    private function parseExcel(string $xlsxContent, ?string $sheetGid = null): ?array
    {
        if ($xlsxContent === '' || strlen($xlsxContent) > (int) $this->config['max_file_size']) {
            return null;
        }

        $cacheKey = md5($xlsxContent . ($sheetGid ?? ''));
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'api_theme_xlsx_');
        if (!$tempFile) {
            return null;
        }

        try {
            file_put_contents($tempFile, $xlsxContent, LOCK_EX);

            // Get row config first to create read filter
            $headerRow = $this->config['header_row'] ?? ProductImportConfig::HEADER_ROW;
            $dataRowStart = $this->config['data_row_start'] ?? ProductImportConfig::DATA_ROW_START;
            $maxRows = (int) $this->config['max_rows'];

            // Create read filter to only read necessary rows (header + data rows)
            $readFilter = new class($headerRow, $dataRowStart, $maxRows) implements IReadFilter {
                private int $headerRow;
                private int $dataRowStart;
                private int $maxRows;

                public function __construct(int $headerRow, int $dataRowStart, int $maxRows)
                {
                    $this->headerRow = $headerRow;
                    $this->dataRowStart = $dataRowStart;
                    $this->maxRows = $maxRows;
                }

                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    // Read header row and data rows only
                    return $row === $this->headerRow || ($row >= $this->dataRowStart && $row <= $this->maxRows);
                }
            };

            $reader = new Xlsx();
            // Set read data only to reduce memory usage
            $reader->setReadDataOnly(true);
            // Disable calculation to save memory
            $reader->setReadEmptyCells(false);
            // Set read filter to only read necessary rows
            $reader->setReadFilter($readFilter);
            
            $spreadsheet = $reader->load($tempFile);
            $worksheet = $spreadsheet->getActiveSheet();
            
            // Disable calculation engine completely to save memory
            Calculation::getInstance($spreadsheet)->disableCalculationCache();

            $highestRow = min($worksheet->getHighestRow(), $maxRows);
            $highestColumn = $worksheet->getHighestColumn();
            $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn);

            $headers = $this->parseHeaders($worksheet, $highestColumnIndex, $headerRow);
            $data = $this->parseDataRows($worksheet, $highestRow, $highestColumnIndex, $dataRowStart);

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            $parsed = [
                'headers' => $headers,
                'data' => $data,
            ];

            self::$cache[$cacheKey] = $parsed;

            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf('[GoogleSheetsService] parseExcel success. Headers: %d, Data rows: %d', count($headers), count($data)));
            }

            return $parsed;
        } catch (Throwable $exception) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf('[GoogleSheetsService] parseExcel exception: %s - %s', get_class($exception), $exception->getMessage()));
            }
            return null;
        } finally {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseCsv(string $csvContent, ?string $sheetGid = null): ?array
    {
        if ($csvContent === '' || strlen($csvContent) > (int) $this->config['max_file_size']) {
            return null;
        }

        $cacheKey = md5($csvContent . ($sheetGid ?? ''));
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'api_theme_csv_');
        if (!$tempFile) {
            return null;
        }

        try {
            file_put_contents($tempFile, $csvContent, LOCK_EX);

            $reader = new Csv();
            $reader->setInputEncoding('UTF-8');
            $reader->setDelimiter(',');
            $reader->setEnclosure('"');
            $reader->setSheetIndex(0);

            $spreadsheet = $reader->load($tempFile);
            $worksheet = $spreadsheet->getActiveSheet();

            $highestRow = min($worksheet->getHighestRow(), (int) $this->config['max_rows']);
            $highestColumn = $worksheet->getHighestColumn();
            $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn);

            // Get row config from ProductImportConfig (or use defaults)
            $headerRow = $this->config['header_row'] ?? ProductImportConfig::HEADER_ROW;
            $dataRowStart = $this->config['data_row_start'] ?? ProductImportConfig::DATA_ROW_START;

            $headers = $this->parseHeaders($worksheet, $highestColumnIndex, $headerRow);
            $data = $this->parseDataRows($worksheet, $highestRow, $highestColumnIndex, $dataRowStart);

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            $parsed = [
                'headers' => $headers,
                'data' => $data,
            ];

            self::$cache[$cacheKey] = $parsed;

            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf('[GoogleSheetsService] parseCsv success. Headers: %d, Data rows: %d', count($headers), count($data)));
            }

            return $parsed;
        } catch (Throwable $exception) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf('[GoogleSheetsService] parseCsv exception: %s - %s', get_class($exception), $exception->getMessage()));
                error_log(sprintf('[GoogleSheetsService] parseCsv stack trace: %s', $exception->getTraceAsString()));
            }
            return null;
        } finally {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
        }
    }

    /**
     * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $worksheet
     * @param int $highestColumnIndex
     * @param int $headerRow Row number containing headers (1-based)
     * @return array<int, string>
     */
    private function parseHeaders($worksheet, int $highestColumnIndex, int $headerRow = 1): array
    {
        $range = 'A' . $headerRow . ':' . Coordinate::stringFromColumnIndex($highestColumnIndex) . $headerRow;
        $headerCells = $worksheet->rangeToArray($range, null, true, false, false);

        $headers = [];
        foreach ($headerCells[0] ?? [] as $index => $header) {
            $headers[$index] = ($header !== null && $header !== '')
                ? trim((string) $header)
                : 'Column_' . ($index + 1);
        }

        return $headers;
    }

    /**
     * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $worksheet
     * @param int $highestRow
     * @param int $highestColumnIndex
     * @param int $dataRowStart Row number to start reading data from (1-based)
     * @return array<int, array<int, mixed>>
     */
    private function parseDataRows($worksheet, int $highestRow, int $highestColumnIndex, int $dataRowStart = 2): array
    {
        $rows = [];
        $batchSize = 100;

        // Start from dataRowStart (1-based), so if dataRowStart = 2, we start at row 2
        for ($start = $dataRowStart; $start <= $highestRow; $start += $batchSize) {
            $end = min($start + $batchSize - 1, $highestRow);
            $range = 'A' . $start . ':' . Coordinate::stringFromColumnIndex($highestColumnIndex) . $end;
            $batchRows = $worksheet->rangeToArray($range, null, true, false, false);

            foreach ($batchRows as $row) {
                $hasValue = array_filter($row, static function ($cell) {
                    return $cell !== null && trim((string) $cell) !== '';
                });

                if (!empty($hasValue)) {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * Map parsed CSV data using mapping strategy.
     *
     * @param array<string, mixed> $parsed Parsed CSV data
     * @param ImportMappingStrategy $strategy Mapping strategy
     * @return array<string, mixed>|null
     */
    private function mapData(array $parsed, ImportMappingStrategy $strategy): ?array
    {
        if (!isset($parsed['data']) || !is_array($parsed['data'])) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[GoogleSheetsService] mapData: parsed data is not an array or missing');
            }
            return null;
        }

        $rows = $parsed['data'];
        $mappedItems = [];

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf('[GoogleSheetsService] mapData: processing %d rows', count($rows)));
        }

        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }

            $mappedRow = $strategy->mapRow($row);
            if ($mappedRow !== null) {
                $mappedItems[] = $mappedRow;
            } elseif (defined('WP_DEBUG') && WP_DEBUG && $index < 3) {
                error_log(sprintf('[GoogleSheetsService] mapData: row %d was filtered out by strategy', $index + 1));
            }
        }

        if (empty($mappedItems)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log(sprintf('[GoogleSheetsService] mapData: no mapped items after processing %d rows', count($rows)));
            }
            return null;
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf('[GoogleSheetsService] mapData: successfully mapped %d items from %d rows', count($mappedItems), count($rows)));
        }

        return [
            'headers' => $parsed['headers'] ?? [],
            'data' => $mappedItems,
        ];
    }

    /**
     * Clear static cache (useful for tests).
     */
    public static function clearCache(): void
    {
        self::$cache = [];
    }
}

