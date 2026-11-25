<?php
defined('BASEPATH') OR exit('No direct script access allowed');

function ensure_test_sections_schema($db)
{
    if (!$db->table_exists('TEST_SECTIONS')) {
        $db->query('CREATE TABLE IF NOT EXISTS `TEST_SECTIONS` (
            `SECTION_ID` int unsigned NOT NULL AUTO_INCREMENT,
            `TEST_ID` int unsigned NOT NULL,
            `SECTION_NAME` varchar(255) NOT NULL,
            `SORT_ORDER` int unsigned NOT NULL DEFAULT 1,
            `CREATED_ON` datetime DEFAULT NULL,
            PRIMARY KEY (`SECTION_ID`),
            KEY `idx_test_sections_test` (`TEST_ID`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    if (!$db->field_exists('USE_SECTIONS', 'TEST_SERIES')) {
        $db->query('ALTER TABLE `TEST_SERIES` ADD COLUMN `USE_SECTIONS` TINYINT(1) NOT NULL DEFAULT 0');
    }

    if (!$db->field_exists('SECTION_ID', 'TEST_QUESTION_MAPPING')) {
        $db->query('ALTER TABLE `TEST_QUESTION_MAPPING` ADD COLUMN `SECTION_ID` int unsigned NULL DEFAULT NULL');
    }
    if (!$db->field_exists('QUESTION_SORT', 'TEST_QUESTION_MAPPING')) {
        $db->query('ALTER TABLE `TEST_QUESTION_MAPPING` ADD COLUMN `QUESTION_SORT` int unsigned NULL DEFAULT NULL');
    }

    // How many options a student may tick (Value Test check-in questions, e.g. "choose up to two").
    if ($db->table_exists('TEST_SERIES_QUESTIONS') && !$db->field_exists('MAX_SELECTIONS', 'TEST_SERIES_QUESTIONS')) {
        $db->query('ALTER TABLE `TEST_SERIES_QUESTIONS` ADD COLUMN `MAX_SELECTIONS` TINYINT UNSIGNED NOT NULL DEFAULT 1');
    }

    ensure_question_html_column_capacity($db);

    return true;
}

/**
 * Question titles / test instructions store HTML (CKEditor source). VARCHAR truncates or
 * rejects the save under strict SQL mode — the field then "reverts" to the old short text.
 */
function ensure_question_html_column_capacity($db)
{
    if ($db->table_exists('TEST_SERIES_QUESTIONS') && $db->field_exists('QUESTION_NAME', 'TEST_SERIES_QUESTIONS')) {
        $col = $db->query("SHOW COLUMNS FROM `TEST_SERIES_QUESTIONS` LIKE 'QUESTION_NAME'")->row_array();
        $type = strtolower((string) ($col['Type'] ?? $col['type'] ?? ''));
        if ($type !== '' && strpos($type, 'mediumtext') === false && strpos($type, 'longtext') === false) {
            $db->query('ALTER TABLE `TEST_SERIES_QUESTIONS` MODIFY `QUESTION_NAME` MEDIUMTEXT NULL');
        }
    }
    if ($db->table_exists('TEST_SERIES') && $db->field_exists('TEST_INSTRUCTIONS', 'TEST_SERIES')) {
        $col = $db->query("SHOW COLUMNS FROM `TEST_SERIES` LIKE 'TEST_INSTRUCTIONS'")->row_array();
        $type = strtolower((string) ($col['Type'] ?? $col['type'] ?? ''));
        if ($type !== '' && strpos($type, 'mediumtext') === false && strpos($type, 'longtext') === false && strpos($type, 'text') === false) {
            $db->query('ALTER TABLE `TEST_SERIES` MODIFY `TEST_INSTRUCTIONS` MEDIUMTEXT NULL');
        }
    }
}

/**
 * Levels whose student-facing scores are doubled (client methodology: these levels
 * are scored ×2 on the student results table). Admin report keeps raw counts.
 */
function value_test_student_level_multipliers()
{
    return [2 => 2, 7 => 2];
}

/**
 * Student-facing "Next Door Inventory" results table: one row per level (2,3,4…),
 * numbers only, Me / Not me only. Group/Individual and pair sums are admin-only.
 *
 * @return array<int, array{label:string, me:int, not_me:int}>
 */
function value_test_student_result_rows(array $data)
{
    $multipliers = value_test_student_level_multipliers();
    $rows = [];
    foreach ($data['values_summary'] ?? [] as $v) {
        $vn = (int) $v['value_number'];
        $m = $multipliers[$vn] ?? 1;
        $rows[] = [
            'label'  => (string) $vn,
            'me'     => (int) ($v['counts']['me'] ?? 0) * $m,
            'not_me' => (int) ($v['counts']['not_me'] ?? 0) * $m,
        ];
    }
    return $rows;
}

/**
 * Value Test check-in questions: in a test with "Use sections" on, any mapped question that is
 * not in a segment. They are asked first and never scored. Ordered as the student sees them.
 *
 * @return int[]
 */
function value_test_checkin_question_ids($db, $test_id)
{
    $test_id = (int) $test_id;
    if ($test_id <= 0) {
        return [];
    }
    ensure_test_sections_schema($db);
    $row = $db->query('SELECT COALESCE(USE_SECTIONS, 0) AS USE_SECTIONS FROM TEST_SERIES WHERE TEST_ID = ?', [$test_id])->row_array();
    if (empty($row) || (int) ($row['USE_SECTIONS'] ?? 0) !== 1) {
        return [];
    }
    $sql = "
        SELECT tqm.QUESTION_ID
        FROM TEST_QUESTION_MAPPING tqm
        LEFT JOIN TEST_SECTIONS sec ON sec.SECTION_ID = tqm.SECTION_ID AND sec.TEST_ID = tqm.TEST_ID
        WHERE tqm.TEST_ID = ?
          AND sec.SECTION_ID IS NULL
          AND EXISTS (SELECT 1 FROM TEST_SECTIONS s2 WHERE s2.TEST_ID = tqm.TEST_ID)
        ORDER BY tqm.QUESTION_ID ASC, tqm.ID ASC
    ";
    $ids = [];
    foreach ($db->query($sql, [$test_id])->result_array() as $r) {
        $ids[] = (int) $r['QUESTION_ID'];
    }
    return array_values(array_unique($ids));
}

/** Strip HTML/entities (incl. &nbsp;) from stored question/option text for plain display. */
function value_test_plain_text($html)
{
    $t = html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8');
    $t = str_replace("\xC2\xA0", ' ', $t);
    return trim(preg_replace('/\s+/u', ' ', $t));
}

/** Section index 1 → value 2, 2 → 3, … */
function value_number_from_section_sort($sectionSortOrder)
{
    return (int) $sectionSortOrder + 1;
}

function is_even_value_number($valueNumber)
{
    return ((int) $valueNumber) % 2 === 0;
}

function value_test_empty_counts()
{
    return ['me' => 0, 'dont_care' => 0, 'not_me' => 0];
}

function value_test_load_question_section_map($db, $test_id)
{
    ensure_test_sections_schema($db);
    $test_id = (int) $test_id;
    if ($test_id <= 0) {
        return ['sections' => [], 'by_question' => []];
    }

    $sections = [];
    $db->where('TEST_ID', $test_id);
    $db->order_by('SORT_ORDER', 'ASC');
    foreach ($db->get('TEST_SECTIONS')->result_array() as $sec) {
        $sort = (int) ($sec['SORT_ORDER'] ?? 0);
        $sid = (int) $sec['SECTION_ID'];
        $sections[$sid] = [
            'section_id'   => $sid,
            'section_name' => $sec['SECTION_NAME'],
            'sort_order'   => $sort,
            'value_number' => value_number_from_section_sort($sort),
            'counts'       => value_test_empty_counts(),
            'weighted_me'  => 0.0,
            'weighted_not_me' => 0.0,
        ];
    }

    $byQuestion = [];
    $sql = "
        SELECT tqm.QUESTION_ID, tqm.SECTION_ID, sec.SECTION_NAME, sec.SORT_ORDER AS SECTION_SORT
        FROM TEST_QUESTION_MAPPING tqm
        LEFT JOIN TEST_SECTIONS sec ON sec.SECTION_ID = tqm.SECTION_ID
        WHERE tqm.TEST_ID = ?
    ";
    foreach ($db->query($sql, [$test_id])->result_array() as $row) {
        $qid = (int) $row['QUESTION_ID'];
        $sid = (int) ($row['SECTION_ID'] ?? 0);
        $sort = (int) ($row['SECTION_SORT'] ?? 0);
        $byQuestion[$qid] = [
            'section_id'   => $sid ?: null,
            'section_name' => $row['SECTION_NAME'] ?? '',
            'value_number' => $sid > 0 && $sort > 0 ? value_number_from_section_sort($sort) : null,
        ];
    }

    return ['sections' => $sections, 'by_question' => $byQuestion];
}

function value_test_apply_section_analytics(array &$data, $db, $test_id)
{
    $test_id = (int) $test_id;
    $useSections = false;
    if ($test_id > 0) {
        $row = $db->query('SELECT COALESCE(USE_SECTIONS, 0) AS USE_SECTIONS FROM TEST_SERIES WHERE TEST_ID = ?', [$test_id])->row_array();
        $useSections = !empty($row) && (int) ($row['USE_SECTIONS'] ?? 0) === 1;
    }

    $data['has_section_analytics'] = false;
    $data['values_summary'] = [];
    $data['pair_values_summary'] = [];
    if (!$useSections) {
        return;
    }

    $map = value_test_load_question_section_map($db, $test_id);
    $sections = $map['sections'];
    $byQ = $map['by_question'];

    $valuesSummary = [];
    foreach ($sections as $sec) {
        $vn = (int) ($sec['value_number'] ?? 0);
        if ($vn <= 0) {
            continue;
        }
        $valuesSummary[$vn] = [
            'value_number' => $vn,
            'section_name' => $sec['section_name'] ?? '',
            'counts'       => value_test_empty_counts(),
        ];
    }

    $even = value_test_empty_counts();
    $odd = value_test_empty_counts();

    foreach ($data['question_analysis'] as &$qa) {
        $qid = (int) ($qa['question_id'] ?? 0);
        $meta = $byQ[$qid] ?? null;
        $bucket = $qa['choice_bucket'] ?? '';
        $weighted = (float) ($qa['weighted_score'] ?? 0);

        $qa['section_id'] = $meta['section_id'] ?? null;
        $qa['section_name'] = $meta['section_name'] ?? '';
        $qa['value_number'] = $meta['value_number'] ?? null;

        $sid = (int) ($meta['section_id'] ?? 0);
        if ($sid > 0 && isset($sections[$sid]) && $bucket !== '') {
            $sections[$sid]['counts'][$bucket]++;
            if ($bucket === 'me') {
                $sections[$sid]['weighted_me'] += $weighted;
            } elseif ($bucket === 'not_me') {
                $sections[$sid]['weighted_not_me'] += $weighted;
            }

            $vn = (int) $sections[$sid]['value_number'];
            if (!isset($valuesSummary[$vn])) {
                $valuesSummary[$vn] = [
                    'value_number' => $vn,
                    'section_name' => $sections[$sid]['section_name'],
                    'counts'       => value_test_empty_counts(),
                ];
            }
            $valuesSummary[$vn]['counts'][$bucket]++;

            if (is_even_value_number($vn)) {
                $even[$bucket]++;
            } else {
                $odd[$bucket]++;
            }
        }
    }
    unset($qa);

    ksort($valuesSummary);
    $data['sections_summary'] = array_values($sections);
    usort($data['sections_summary'], function ($a, $b) {
        return ($a['sort_order'] ?? 0) <=> ($b['sort_order'] ?? 0);
    });
    foreach ($data['sections_summary'] as &$s) {
        $s['weighted_me'] = round((float) $s['weighted_me'], 2);
        $s['weighted_not_me'] = round((float) $s['weighted_not_me'], 2);
    }
    unset($s);

    // Consecutive pairs (2+3, 4+5, 6+7, …): even value + the odd value after it.
    $pairs = [];
    foreach (array_keys($valuesSummary) as $vn) {
        $start = is_even_value_number($vn) ? $vn : $vn - 1;
        if ($start < 2 || isset($pairs[$start])) {
            continue;
        }
        $counts = value_test_empty_counts();
        foreach ([$start, $start + 1] as $member) {
            if (!isset($valuesSummary[$member])) {
                continue;
            }
            foreach ($counts as $k => $_) {
                $counts[$k] += (int) ($valuesSummary[$member]['counts'][$k] ?? 0);
            }
        }
        $pairs[$start] = [
            'label'  => $start . '+' . ($start + 1),
            'values' => [$start, $start + 1],
            'counts' => $counts,
        ];
    }
    ksort($pairs);

    $data['values_summary'] = array_values($valuesSummary);
    $data['even_values_summary'] = $even;
    $data['odd_values_summary'] = $odd;
    $data['pair_values_summary'] = array_values($pairs);
    $data['has_section_analytics'] = count($sections) > 0;
}
