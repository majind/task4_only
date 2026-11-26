<?php
/**
 * CLI importer for local/parser/vacancy.csv.
 * Default: validate without writing. Add --import to write.
 * Repeated imports skip elements with the same source XML_ID.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the command line.');
}

set_time_limit(0);
define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_CHECK', true);
define('NO_AGENT_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 2);
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

function cleanValue($value)
{
    $value = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = str_replace(["\xC2\xA0", '\\n', '\\r'], [' ', ' ', ' '], $value);
    return trim(preg_replace('/\s+/u', ' ', $value));
}

function valueKey($value)
{
    return mb_strtolower(cleanValue($value), 'UTF-8');
}

function textItems($value)
{
    $value = str_replace(['\\n', '\\r', "\r\n", "\r"], ["\n", '', "\n", "\n"], $value);
    $parts = preg_split('/[\x{2022}\n]+/u', $value);
    $result = [];
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part !== '') {
            $result[] = $part;
        }
    }
    return $result;
}

try {
    if (!\Bitrix\Main\Loader::includeModule('iblock')) {
        throw new RuntimeException('Cannot load iblock module.');
    }
    $iblockId = 5;
    $write = in_array('--import', $argv, true);
    $iblock = CIBlock::GetByID($iblockId)->Fetch();
    if (!$iblock || $iblock['CODE'] !== 'VACANCIES') {
        throw new RuntimeException('IBlock 5 is not VACANCIES. Check the ID.');
    }

    $properties = [];
    $rs = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
    while ($property = $rs->Fetch()) {
        $properties[$property['CODE']] = $property;
    }
    $listColumns = ['OFFICE' => 1, 'LOCATION' => 2, 'TYPE' => 8,
        'ACTIVITY' => 9, 'SCHEDULE' => 10, 'FIELD' => 11];
    $required = array_merge(array_keys($listColumns),
        ['SALARY_TYPE', 'SALARY_VALUE', 'REQUIRE', 'DUTY', 'CONDITIONS', 'EMAIL', 'DATE']);
    foreach ($required as $code) {
        if (!isset($properties[$code])) {
            throw new RuntimeException('Missing property: ' . $code);
        }
    }
    foreach (array_merge(array_keys($listColumns), ['SALARY_TYPE']) as $code) {
        if ($properties[$code]['PROPERTY_TYPE'] !== 'L') {
            throw new RuntimeException('Property must be a List: ' . $code);
        }
    }

    $enums = [];
    $rs = CIBlockPropertyEnum::GetList([], ['IBLOCK_ID' => $iblockId]);
    while ($enum = $rs->Fetch()) {
        $enums[$enum['PROPERTY_CODE']][valueKey($enum['VALUE'])] = (int) $enum['ID'];
    }
    $missing = [];
    $enumWriter = new CIBlockPropertyEnum();
    $resolveEnum = function ($code, $value) use (&$enums, &$missing, $properties, $write, $enumWriter) {
        $value = cleanValue($value);
        if ($value === '' || $value === '-') {
            return false;
        }
        $key = valueKey($value);
        if (isset($enums[$code][$key])) {
            return $enums[$code][$key];
        }
        $missing[$code][$key] = $value;
        if (!$write) {
            return false;
        }
        $id = $enumWriter->Add(['PROPERTY_ID' => $properties[$code]['ID'],
            'VALUE' => $value, 'SORT' => 500, 'DEF' => 'N',
            'XML_ID' => 'csv_' . md5($key)]);
        if (!$id) {
            throw new RuntimeException('Cannot create enum: ' . $code . ' = ' . $value);
        }
        $enums[$code][$key] = (int) $id;
        return (int) $id;
    };

    $handle = fopen(__DIR__ . '/vacancy.csv', 'rb');
    if (!$handle) {
        throw new RuntimeException('Cannot open vacancy.csv beside this script.');
    }
    $header = fgetcsv($handle, 0, ',', '"', '');
    if (!$header || count($header) !== 15) {
        throw new RuntimeException('CSV header must have 15 columns.');
    }
    // Parse and validate all records before making any writes.
    $rows = [];
    $sourceIds = [];
    $record = 1;
    while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        $record++;
        if ($row === [null]) {
            continue;
        }
        if (count($row) !== 15 || cleanValue($row[0]) === '') {
            throw new RuntimeException('Invalid CSV record: ' . $record);
        }
        if (cleanValue($row[3]) === '') {
            echo 'WARNING: skipped CSV record ' . $record
                . ' (source ' . cleanValue($row[0]) . '): empty vacancy name.' . "\n";
            continue;
        }
        $sourceId = cleanValue($row[0]);
        if (isset($sourceIds[$sourceId])) {
            throw new RuntimeException('Duplicate source number: ' . $sourceId);
        }
        $sourceIds[$sourceId] = true;
        $rows[] = $row;
    }
    fclose($handle);

    echo $write ? "MODE: IMPORT\n" : "MODE: CHECK ONLY (no writes)\n";
    $added = 0;
    $skipped = 0;
    $pending = 0;
    $element = new CIBlockElement();
    foreach ($rows as $row) {
        $xmlId = 'trainee_vacancy_csv_' . cleanValue($row[0]);
        $existing = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId,
            '=XML_ID' => $xmlId, 'CHECK_PERMISSIONS' => 'N'], false, ['nTopCount' => 1], ['ID'])->Fetch();
        if ($existing) {
            $skipped++;
            continue;
        }
        $props = [];
        foreach ($listColumns as $code => $column) {
            $props[$code] = $resolveEnum($code, $row[$column]);
        }
        $salary = cleanValue($row[7]);
        $salaryType = '';
        $salaryValue = '';
        if ($salary !== '' && $salary !== '-') {
            if (preg_match('/договор[её]н|договорная/ui', $salary)) {
                $salaryType = 'Договорная';
            } elseif (preg_match('/^(от|до)\s*(.+)$/ui', $salary, $matches)) {
                $salaryType = mb_strtoupper($matches[1], 'UTF-8');
                $salaryValue = trim($matches[2]);
            } else {
                $salaryType = '=';
                $salaryValue = $salary;
            }
        }
        $props['SALARY_TYPE'] = $resolveEnum('SALARY_TYPE', $salaryType);
        $props['SALARY_VALUE'] = $salaryValue;
        $props['EMAIL'] = cleanValue($row[12]);
        $props['DATE'] = ConvertTimeStamp(time(), 'FULL');
        foreach (['REQUIRE' => 4, 'DUTY' => 5, 'CONDITIONS' => 6] as $code => $column) {
            $items = textItems($row[$column]);
            $props[$code] = $properties[$code]['MULTIPLE'] === 'Y' ? $items : implode("\n", $items);
        }
        // Match the supplied reference: empty or 0 = inactive, nonzero = active.
        $active = cleanValue($row[14]);
        $fields = ['IBLOCK_ID' => $iblockId, 'XML_ID' => $xmlId,
            'NAME' => cleanValue($row[3]),
            'ACTIVE' => ($active !== '' && $active !== '0') ? 'Y' : 'N',
            'PROPERTY_VALUES' => $props];
        if (!$write) {
            $pending++;
            continue;
        }
        $id = $element->Add($fields);
        if (!$id) {
            throw new RuntimeException('Source ' . $row[0] . ': ' . $element->LAST_ERROR);
        }
        $added++;
        echo 'Added source ' . $row[0] . ', ID ' . $id . "\n";
    }
    echo 'CSV records: ' . count($rows) . "\n";
    echo "Added: $added; already imported (skipped): $skipped; would add: $pending\n";
    $count = 0;
    foreach ($missing as $code => $values) {
        foreach ($values as $value) {
            $count++;
            echo ($write ? 'Created enum: ' : 'Missing enum: ') . $code . ' = ' . $value . "\n";
        }
    }
    echo "New enum values: $count\nDONE\n";
} catch (\Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
