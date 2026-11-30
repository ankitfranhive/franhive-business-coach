<?php
defined('BASEPATH') OR exit('No direct script access allowed');

if (!function_exists('test_report_decode_responses')) {
    function test_report_decode_responses(array $row)
    {
        $raw = $row['USER_RESPONSE'] ?? $row['user_response'] ?? '';
        $payload = !empty($raw) ? json_decode($raw, true) : [];
        if (is_array($payload) && isset($payload['responses']) && is_array($payload['responses'])) {
            return $payload['responses'];
        }
        return is_array($payload) ? $payload : [];
    }
}

if (!function_exists('test_report_disc_pdf_data')) {
    /** Type 1 — Most/Least (DISC-style) report data for PDF/HTML views. */
    function test_report_disc_pdf_data(array $row)
    {
        $responses = test_report_decode_responses($row);
        $most_likely_counts = [];
        $least_likely_counts = [];

        foreach ($responses as $response) {
            if (!empty($response['most_likely'])) {
                $k = $response['most_likely'];
                if (!isset($most_likely_counts[$k])) {
                    $most_likely_counts[$k] = 0;
                }
                $most_likely_counts[$k]++;
            }
            if (!empty($response['least_likely'])) {
                $k = $response['least_likely'];
                if (!isset($least_likely_counts[$k])) {
                    $least_likely_counts[$k] = 0;
                }
                $least_likely_counts[$k]++;
            }
        }

        foreach (['option_1', 'option_2', 'option_3', 'option_4'] as $opt) {
            if (!isset($most_likely_counts[$opt])) {
                $most_likely_counts[$opt] = 0;
            }
            if (!isset($least_likely_counts[$opt])) {
                $least_likely_counts[$opt] = 0;
            }
        }

        return [
            'user_data'           => $row,
            'responses'           => $responses,
            'most_likely_counts'  => $most_likely_counts,
            'least_likely_counts' => $least_likely_counts,
        ];
    }
}

if (!function_exists('test_report_brs_pdf_data')) {
    /** Types 4 & 5 — BRS / scale report data (shared by user + admin PDF). */
    function test_report_brs_pdf_data($CI, array $row)
    {
        $testType = (int)($row['TEST_TYPE'] ?? 0);
        $responses = test_report_decode_responses($row);

        $data = [
            'user_data'          => $row,
            'attempted'          => 0,
            'total_marks_gained' => 0,
            'user_score'         => null,
            'interpretation'     => null,
            'question_analysis'  => [],
            'brs_table'          => [],
            'show_brs_extras'    => false,
        ];

        $questionIds = array_values(array_unique(
            array_map('intval', array_filter(array_column($responses, 'question_id')))
        ));

        $questionsById = [];
        if ($questionIds) {
            $CI->db->select('QUESTION_ID, QUESTION_NAME');
            $CI->db->where_in('QUESTION_ID', $questionIds);
            foreach ($CI->db->get('TEST_SERIES_QUESTIONS')->result_array() as $q) {
                $questionsById[(int)$q['QUESTION_ID']] = $q;
            }
        }

        $optionsByQid = [];
        if ($questionIds) {
            $CI->db->select('QUESTION_ID, OPTION_TEXT, SORT_ORDER');
            $CI->db->where_in('QUESTION_ID', $questionIds);
            $CI->db->order_by('QUESTION_ID', 'ASC');
            $CI->db->order_by('SORT_ORDER', 'ASC');
            foreach ($CI->db->get('TEST_SERIES_QUESTION_OPTIONS')->result_array() as $o) {
                $qid = (int)$o['QUESTION_ID'];
                $key = 'option_' . (int)$o['SORT_ORDER'];
                $optionsByQid[$qid][$key] = (string)($o['OPTION_TEXT'] ?? '');
            }
        }

        if ($testType === 4) {
            $data['show_brs_extras'] = true;
            $reverseQNumbers = [2, 4, 6];
            $attempted = 0;
            $total = 0;
            $analysis = [];

            foreach ($responses as $r) {
                $qid = isset($r['question_id']) ? (int)$r['question_id'] : 0;
                if (!$qid || !isset($questionsById[$qid])) {
                    continue;
                }
                $selectedKey = (string)($r['selected_option'] ?? '');
                if ($selectedKey === '') {
                    continue;
                }
                $selectedN = (int)str_replace('option_', '', $selectedKey);
                if ($selectedN < 1 || $selectedN > 5) {
                    $selectedN = 0;
                }
                $qText = (string)$questionsById[$qid]['QUESTION_NAME'];
                $qNumber = 0;
                if (preg_match('/\[Q-(\d+)\s*For\s*BRS\]/i', $qText, $m)) {
                    $qNumber = (int)$m[1];
                }
                $isReverse = in_array($qNumber, $reverseQNumbers, true);
                $marks = $selectedN > 0 ? ($isReverse ? (6 - $selectedN) : $selectedN) : 0;
                $attempted++;
                $total += $marks;
                $analysis[] = [
                    'question_id'    => $qid,
                    'question_text'  => $qText,
                    'your_answer'    => $optionsByQid[$qid][$selectedKey] ?? $selectedKey,
                    'answer_key'     => $selectedKey,
                    'marks'          => $marks,
                    'reverse_scored' => $isReverse ? 1 : 0,
                    'time_spent'     => isset($r['time_spent']) ? (int)$r['time_spent'] : 0,
                ];
            }

            $totalQuestions = !empty($row['TOTAL_QUESTIONS']) ? (int)$row['TOTAL_QUESTIONS'] : max(1, $attempted);
            $avg = $totalQuestions > 0 ? round($total / $totalQuestions, 2) : 0;
            $interpretation = 'Low resilience';
            if ($avg >= 4.31) {
                $interpretation = 'High resilience';
            } elseif ($avg >= 3.00) {
                $interpretation = 'Normal resilience';
            }

            $data['attempted'] = $attempted;
            $data['total_marks_gained'] = $total;
            $data['user_score'] = $avg;
            $data['interpretation'] = $interpretation;
            $data['question_analysis'] = $analysis;
            $data['brs_table'] = [
                ['range' => '1.00 - 2.99', 'label' => 'Low resilience'],
                ['range' => '3.00 - 4.30', 'label' => 'Normal resilience'],
                ['range' => '4.31 - 5.00', 'label' => 'High resilience'],
            ];
            return $data;
        }

        if ($testType === 5) {
            $attempted = 0;
            $total = 0;
            $analysis = [];
            foreach ($responses as $r) {
                $qid = isset($r['question_id']) ? (int)$r['question_id'] : 0;
                if (!$qid || !isset($questionsById[$qid])) {
                    continue;
                }
                $selectedKey = (string)($r['selected_option'] ?? '');
                if ($selectedKey === '') {
                    continue;
                }
                $selectedN = (int)str_replace('option_', '', $selectedKey);
                if ($selectedN < 1) {
                    $selectedN = 0;
                }
                $marks = $selectedN;
                $attempted++;
                $total += $marks;
                $analysis[] = [
                    'question_id'    => $qid,
                    'question_text'  => (string)$questionsById[$qid]['QUESTION_NAME'],
                    'your_answer'    => $optionsByQid[$qid][$selectedKey] ?? $selectedKey,
                    'answer_key'     => $selectedKey,
                    'marks'          => $marks,
                    'reverse_scored' => 0,
                    'time_spent'     => isset($r['time_spent']) ? (int)$r['time_spent'] : 0,
                ];
            }
            $data['attempted'] = $attempted;
            $data['total_marks_gained'] = $total;
            $data['question_analysis'] = $analysis;
            return $data;
        }

        return $data;
    }
}

if (!function_exists('value_test_normalize_option_text')) {
    function value_test_normalize_option_text($text)
    {
        $t = strtolower(trim(strip_tags((string)$text)));
        $t = preg_replace('/[\x{2019}\x{2018}\']/u', "'", $t);
        $t = preg_replace('/\s+/', ' ', $t);
        return $t;
    }
}

if (!function_exists('value_test_classify_single_option')) {
    /**
     * Classify one option as me | dont_care | not_me using label text, then position rules.
     *
     * @param string $optionText
     * @param int    $sortOrder   1-based SORT_ORDER
     * @param int    $totalOptions number of options on this question
     */
    function value_test_classify_single_option($optionText, $sortOrder, $totalOptions)
    {
        $t = value_test_normalize_option_text($optionText);
        $sortOrder = (int)$sortOrder;
        $totalOptions = max(1, (int)$totalOptions);

        if ($t !== '' && preg_match('/\bnot\s*me\b|\bnotme\b/', $t)) {
            return 'not_me';
        }
        if ($t !== '' && preg_match("/\b(don'?t|do not)\s*care\b|\bdont\s*care\b|\bi don'?t care\b/", $t)) {
            return 'dont_care';
        }
        if ($t === 'me' || ($t !== '' && preg_match('/^me\b/', $t) && !preg_match('/\bnot\s*me\b/', $t))) {
            return 'me';
        }

        if ($totalOptions === 2) {
            if ($sortOrder === 1) {
                return 'me';
            }
            if ($sortOrder === 2) {
                return 'not_me';
            }
        }

        if ($totalOptions >= 3) {
            if ($sortOrder === 1) {
                return 'me';
            }
            if ($sortOrder === 2) {
                return 'dont_care';
            }
            if ($sortOrder === 3) {
                return 'not_me';
            }
        }

        if ($sortOrder === 1) {
            return 'me';
        }
        if ($sortOrder === $totalOptions) {
            return 'not_me';
        }

        return 'dont_care';
    }
}

if (!function_exists('value_test_build_option_class_map')) {
    /** @return array<string, string> option_1 => me|dont_care|not_me */
    function value_test_build_option_class_map(array $optionsKeyed)
    {
        $bySort = [];
        foreach ($optionsKeyed as $key => $text) {
            $n = (int)str_replace('option_', '', (string)$key);
            if ($n > 0) {
                $bySort[$n] = (string)$text;
            }
        }
        ksort($bySort);
        $total = count($bySort);
        if ($total === 0) {
            return [];
        }

        $map = [];
        foreach ($bySort as $sort => $text) {
            $map['option_' . $sort] = value_test_classify_single_option($text, $sort, $total);
        }
        return $map;
    }
}

if (!function_exists('test_report_value_pdf_data')) {
    /**
     * Type 6 — Value test: Me / I don't care / Not me (by option label; 2-option items = Me + Not me).
     * Weighted totals use QUESTION_MARKS for Me and Not me; I don't care is excluded.
     *
     * @return array<string,mixed>
     */
    function test_report_value_pdf_data($CI, array $row)
    {
        $responses = test_report_decode_responses($row);

        $data = [
            'user_data'            => $row,
            'attempted'            => 0,
            'choice_counts'        => ['me' => 0, 'dont_care' => 0, 'not_me' => 0],
            'weighted_me_total'    => 0.0,
            'weighted_not_me_total'=> 0.0,
            'question_analysis'    => [],
            'checkin_answers'      => [],
        ];

        // Check-in questions (sectioned Value Test, not in any segment): shown to admin, never scored.
        $CI->load->helper('test_sections');
        $test_id = (int) ($row['TEST_ID'] ?? $row['test_id'] ?? 0);
        $checkinQids = value_test_checkin_question_ids($CI->db, $test_id);
        $checkinIndex = array_flip($checkinQids);

        $questionIds = array_values(array_unique(array_merge(
            array_map('intval', array_filter(array_column($responses, 'question_id'))),
            $checkinQids
        )));

        $questionsById = [];
        if ($questionIds) {
            $CI->db->select('QUESTION_ID, QUESTION_NAME, QUESTION_MARKS');
            $CI->db->where_in('QUESTION_ID', $questionIds);
            foreach ($CI->db->get('TEST_SERIES_QUESTIONS')->result_array() as $q) {
                $questionsById[(int)$q['QUESTION_ID']] = $q;
            }
        }

        $optionsByQid = [];
        if ($questionIds) {
            $CI->db->select('QUESTION_ID, OPTION_TEXT, SORT_ORDER');
            $CI->db->where_in('QUESTION_ID', $questionIds);
            $CI->db->order_by('QUESTION_ID', 'ASC');
            $CI->db->order_by('SORT_ORDER', 'ASC');
            foreach ($CI->db->get('TEST_SERIES_QUESTION_OPTIONS')->result_array() as $o) {
                $qid = (int)$o['QUESTION_ID'];
                $key = 'option_' . (int)$o['SORT_ORDER'];
                $optionsByQid[$qid][$key] = (string)($o['OPTION_TEXT'] ?? '');
            }
        }

        $checkinByQid = [];
        foreach ($responses as $r) {
            $qid = isset($r['question_id']) ? (int)$r['question_id'] : 0;
            if (!$qid || !isset($questionsById[$qid])) {
                continue;
            }

            if (isset($checkinIndex[$qid])) {
                $keys = (isset($r['selected_options']) && is_array($r['selected_options']))
                    ? $r['selected_options']
                    : [($r['selected_option'] ?? '')];
                $texts = [];
                foreach ($keys as $k) {
                    $k = (string) $k;
                    if ($k !== '' && isset($optionsByQid[$qid][$k])) {
                        $texts[] = value_test_plain_text($optionsByQid[$qid][$k]);
                    }
                }
                $checkinByQid[$qid] = $texts;
                continue;
            }

            $selectedKey = (string)($r['selected_option'] ?? '');
            if ($selectedKey === '') {
                continue;
            }

            $selectedN = (int)str_replace('option_', '', $selectedKey);
            if ($selectedN < 1) {
                continue;
            }

            $qOpts = $optionsByQid[$qid] ?? [];
            if ($selectedKey !== '' && !isset($qOpts[$selectedKey])) {
                continue;
            }

            $classMap = value_test_build_option_class_map($qOpts);
            $answerText = trim($qOpts[$selectedKey] ?? '');
            $bucket = $classMap[$selectedKey] ?? null;
            if ($bucket === null) {
                $bucket = value_test_classify_single_option(
                    $answerText,
                    $selectedN,
                    count($classMap) ?: count($qOpts)
                );
            }

            $bucketLabels = [
                'me'        => 'Me',
                'dont_care' => "I don't care",
                'not_me'    => 'Not me',
            ];
            $label = $bucketLabels[$bucket] ?? 'Unknown';

            $qMarks = (float)($questionsById[$qid]['QUESTION_MARKS'] ?? 1);
            if ($qMarks < 0) {
                $qMarks = 0;
            }

            if ($answerText === '') {
                $answerText = $label;
            }

            $weighted = 0.0;
            $countsToward = '—';
            if ($bucket === 'me') {
                $data['choice_counts']['me']++;
                $data['weighted_me_total'] += $qMarks;
                $weighted = $qMarks;
                $countsToward = 'Me total';
            } elseif ($bucket === 'dont_care') {
                $data['choice_counts']['dont_care']++;
                $countsToward = 'Excluded from totals';
            } elseif ($bucket === 'not_me') {
                $data['choice_counts']['not_me']++;
                $data['weighted_not_me_total'] += $qMarks;
                $weighted = $qMarks;
                $countsToward = 'Not me total';
            }

            $data['attempted']++;
            $data['question_analysis'][] = [
                'question_id'     => $qid,
                'question_text'   => (string)$questionsById[$qid]['QUESTION_NAME'],
                'your_answer'     => $answerText,
                'choice_key'      => $selectedKey,
                'choice_number'   => $selectedN,
                'choice_bucket'   => $bucket,
                'choice_label'    => $label,
                'question_marks'  => $qMarks,
                'weighted_score'  => $weighted,
                'counts_toward'   => $countsToward,
                'time_spent'      => isset($r['time_spent']) ? (int)$r['time_spent'] : 0,
            ];
        }

        $data['weighted_me_total'] = round($data['weighted_me_total'], 2);
        $data['weighted_not_me_total'] = round($data['weighted_not_me_total'], 2);
        $data['scored_total'] = round($data['weighted_me_total'] + $data['weighted_not_me_total'], 2);

        foreach ($checkinQids as $qid) {
            if (!isset($questionsById[$qid])) {
                continue;
            }
            $data['checkin_answers'][] = [
                'question_id'   => $qid,
                'question_text' => value_test_plain_text($questionsById[$qid]['QUESTION_NAME']),
                'answers'       => $checkinByQid[$qid] ?? [],
            ];
        }

        value_test_apply_section_analytics($data, $CI->db, $test_id);

        return $data;
    }
}

if (!function_exists('value_test_results_sheet_data')) {
    /**
     * Value Test one-page results sheet ("Next Door Inventory"): Date, Name, check-in answers,
     * and the student level table. Used by the student page/PDF and the admin "results sheet" PDF.
     */
    function value_test_results_sheet_data($CI, array $row)
    {
        $CI->load->helper('test_sections');
        $report = test_report_value_pdf_data($CI, $row);

        $rawDate = $row['updated_at'] ?? $row['UPDATED_AT'] ?? $row['created_at'] ?? $row['CREATED_AT'] ?? '';
        $ts = $rawDate ? strtotime($rawDate) : false;

        return [
            'result_rows'     => value_test_student_result_rows($report),
            'checkin_answers' => $report['checkin_answers'] ?? [],
            'student_name'    => $row['NAME'] ?? '',
            'result_date'     => $ts ? date('d M Y', $ts) : '',
            'response_id'     => (int)($row['ID'] ?? $row['id'] ?? 0),
        ];
    }
}

if (!function_exists('test_report_stream_pdf')) {
    function test_report_stream_pdf($html, $filename)
    {
        $dompdf = new Dompdf\Dompdf();
        if (method_exists($dompdf, 'set_option')) {
            $dompdf->set_option('isRemoteEnabled', true);
            $dompdf->set_option('isHtml5ParserEnabled', true);
        }
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream($filename, ['Attachment' => true]);
        exit;
    }
}
