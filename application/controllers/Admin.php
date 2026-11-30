<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Admin extends CI_Controller
{

    /**
     * Index Page for this controller.
     *
     * Maps to the following URL
     * 		http://example.com/index.php/welcome
     *	- or -
     * 		http://example.com/index.php/welcome/index
     *	- or -
     * Since this controller is set as the default controller in
     * config/routes.php, it's displayed at http://example.com/
     *
     * So any other public methods not prefixed with an underscore will
     * map to /index.php/welcome/<method_name>
     * @see https://codeigniter.com/user_guide/general/urls.html
     */

    public function __construct()
    {
        parent::__construct();
        $this->load->model('AdminConsoleModel');
        $this->load->model('User_Model');
        $this->load->model('Permission_Model');
        $this->load->model('LeadModel');
        $this->load->model('LeadTaskModel');
        $this->load->model('KnowledgeCenterModel');
        $this->load->model('Client_Model');
        $this->load->model('LandingPage_Model');
        $this->load->model('Dashboard_Model');
        $this->load->library('session');
    }

    public function index()
    {
        // ---------- keep your existing auth/permission flow ----------
        $permissions = $this->session->userdata('permissions');
    
        if (!$this->session->userdata('logged_in')) {
            redirect('login'); // same as before
        }
    
       $permissions = (!empty($permissions) && !is_array($permissions))
            ? explode(',', $permissions)
            : (array)$permissions;

        if (!in_array('1', $permissions)) {
            redirect('my-courses');

        } else {
    
            // ---------- keep: fetch latest Welcome Note Text from BASIC_CONFIG ----------
            $welcomeConfig = $this->db->select('WELCOME_NOTE_TEXT')
                ->from('BASIC_CONFIG')
                ->order_by('ID', 'DESC')
                ->limit(1)
                ->get()
                ->row_array();
    
            $welcome_note_text = $welcomeConfig['WELCOME_NOTE_TEXT'] ?? null;
            $this->session->set_userdata('welcome_note_text', $welcome_note_text);

            $host      = $this->input->server('HTTP_HOST');
            $parts     = explode('.', (string)$host);
            $subdomain = (count($parts) >= 3) ? $parts[0] : '';
            if (!defined('SUBDOMAIN')) {
                define('SUBDOMAIN', $subdomain);
            }

            $data = $this->Dashboard_Model->get_dashboard_data();
            $data['welcome_note_text'] = $welcome_note_text;
            $this->load->view('dashbaord_new', $data);
        }
    }
    
    



    // public function addTest()
    // {
    // 	$this->load->view('admin_console');
    // }


    public function getAllQuestions()
    {
        $this->load_test_admin_schema();
        $data['questions'] = [];
        $data['questions_ajax'] = true;

        $this->load->view('test_questions_listing', $data);
    }

    public function addQuestion()
{
    $this->load_test_admin_schema();
    if ($this->input->post()) {

        $question_type = (int) $this->input->post('question_type', true);

        // TinyMCE content: don't xss_clean at input time
        $question_name = $this->input->post('question_name', false);

        $questionData = [
            'QUESTION_NAME'  => $question_name,
            'QUESTION_MARKS' => (float) $this->input->post('question_marks', true),
            'QUESTION_TYPE'  => $question_type,
            'QUESTION_GROUP' => $this->input->post('question_group', true),
            'MAX_SELECTIONS' => min(10, max(1, (int) $this->input->post('max_selections', true))),
            'CREATED_ON'     => date('Y-m-d H:i:s'),
        ];

        $options = [];
        if ($question_type === 1) {

            $option_texts = $this->input->post('option_text', true) ?: [];
            $option_marks = $this->input->post('option_marks', true) ?: [];
            $is_correct   = $this->input->post('is_correct'); // positions array

            $correctSet = [];
            if (is_array($is_correct)) {
                foreach ($is_correct as $v) $correctSet[(int)$v] = true;
            }

            // validate min/max
            $count = count($option_texts);
            if ($count < 2) {
                $this->session->set_flashdata('error', 'Please add at least 2 options.');
                redirect('questions/add'); return;
            }
            if ($count > 10) {
                $this->session->set_flashdata('error', 'Maximum 10 options allowed.');
                redirect('questions/add'); return;
            }
            if (count($correctSet) === 0) {
                $this->session->set_flashdata('error', 'Please select at least one correct option.');
                redirect('questions/add'); return;
            }

            // build options rows
            for ($i = 0; $i < $count; $i++) {
                $text = trim($option_texts[$i] ?? '');
                if ($text === '') continue;

                $pos = $i + 1; // matches checkbox values
                $marks = isset($option_marks[$i]) && $option_marks[$i] !== '' ? (float)$option_marks[$i] : 0;

                $options[] = [
                    'OPTION_TEXT'  => $text,
                    'IS_CORRECT'   => isset($correctSet[$pos]) ? 1 : 0,
                    'OPTION_MARKS' => $marks,
                    'SORT_ORDER'   => $pos
                ];
            }

            if (count($options) < 2) {
                $this->session->set_flashdata('error', 'Please provide at least 2 valid options.');
                redirect('questions/add'); return;
            }
        }

        $saved = $this->AdminConsoleModel->save_question_with_options($questionData, $options);

        if ($saved) {
            $this->session->set_flashdata('success', 'Question added successfully.');
        } else {
            $this->session->set_flashdata('error', 'Failed to add the question. Please try again.');
        }

        redirect('questions');
    }

    $this->load->view('add_question');
}



//     public function addQuestion()
// {
//     // Check if the form is submitted
//     if ($this->input->post()) {

//         // Get sanitized form data
//         $questionData = [
//             'QUESTION_NAME'   => $this->input->post('question_name', true),
//             'QUESTION_MARKS'  => $this->input->post('question_marks', true),
//             'QUESTION_TYPE'   => $this->input->post('question_type', true),
//             'QUESTION_GROUP'  => $this->input->post('question_group', true),
//             'option_1'        => $this->input->post('option_1', true),
//             'option_2'        => $this->input->post('option_2', true),
//             'option_3'        => $this->input->post('option_3', true),
//             'option_4'        => $this->input->post('option_4', true),
//             'is_correct_1'    => $this->input->post('is_correct_1') ? 1 : 0,
//             'is_correct_2'    => $this->input->post('is_correct_2') ? 1 : 0,
//             'is_correct_3'    => $this->input->post('is_correct_3') ? 1 : 0,
//             'is_correct_4'    => $this->input->post('is_correct_4') ? 1 : 0,
//         ];

//         // Save the question using the model
//         if ($this->AdminConsoleModel->save_question($questionData)) {
//             $this->session->set_flashdata('success', 'Question added successfully.');
//         } else {
//             $this->session->set_flashdata('error', 'Failed to add the question. Please try again.');
//         }

//         // Redirect to the question listing page
//         redirect('questions'); // Change this URL as per your route
//     }

//     // Load the 'Add Question' view
//     $this->load->view('add_question');
// }



    // public function editQuestion()
    // {
    //     $question_id = $this->uri->segment(2);

    //     $data['questionData'] = $this->AdminConsoleModel->get_question_details($question_id);
    //     // echo "<pre>";
    //     // print_r( $questions_details);die;
    //     $this->load->view('edit_question_page', $data);
    // }


    public function editQuestion()
{
    $this->load_test_admin_schema();
    $question_id = $this->uri->segment(2);

    $data['questionData'] = $this->AdminConsoleModel->get_question_details($question_id);
    $data['optionsData']  = $this->AdminConsoleModel->get_question_options($question_id);

    $this->load->view('edit_question_page', $data);
}



//     public function update_question()
// {
//     // Check if the form is submitted
//     if ($this->input->post()) {
//         // Get form data
//         $question_id    = $this->input->post('question_id');
//         $question_name  = $this->input->post('question_name');
//         $question_marks = $this->input->post('question_marks');
//         $question_type  = $this->input->post('question_type');

//         // Options (default to empty for safety)
//         $option_1 = $this->input->post('option_1') ?? '';
//         $option_2 = $this->input->post('option_2') ?? '';
//         $option_3 = $this->input->post('option_3') ?? '';
//         $option_4 = $this->input->post('option_4') ?? '';

//         // Correct option checkboxes (default 0 if unchecked)
//         $is_correct_1 = $this->input->post('is_correct_1') ? 1 : 0;
//         $is_correct_2 = $this->input->post('is_correct_2') ? 1 : 0;
//         $is_correct_3 = $this->input->post('is_correct_3') ? 1 : 0;
//         $is_correct_4 = $this->input->post('is_correct_4') ? 1 : 0;

//         // If Question Type is NOT MCQ, clear options and correct flags
//         if ($question_type != 1) {
//             $option_1 = $option_2 = $option_3 = $option_4 = '';
//             $is_correct_1 = $is_correct_2 = $is_correct_3 = $is_correct_4 = 0;
//         }

//         // Prepare data for DB
//         $data = array(
//             'QUESTION_NAME'   => $question_name,
//             'QUESTION_MARKS'  => $question_marks,
//             'QUESTION_TYPE'   => $question_type,
//             'option_1'        => $option_1,
//             'option_2'        => $option_2,
//             'option_3'        => $option_3,
//             'option_4'        => $option_4,
//             'is_correct_1'    => $is_correct_1,
//             'is_correct_2'    => $is_correct_2,
//             'is_correct_3'    => $is_correct_3,
//             'is_correct_4'    => $is_correct_4
//         );

//         // Update in DB
//         $this->AdminConsoleModel->update_question($question_id, $data);

//         // Redirect to the question listing page
//         redirect('questions'); 
//     } else {
//         // Handle direct access without POST
//         redirect('edit-question/' . $this->input->post('question_id')); 
//     }
// }

    
public function update_question()
{
    $this->load_test_admin_schema();
    if ($this->input->post()) {

        $question_id    = (int)$this->input->post('question_id');
        $question_type  = (int)$this->input->post('question_type', true);
        $question_marks = (float)$this->input->post('question_marks', true);

        // TinyMCE: store raw HTML
        $question_name  = $this->input->post('question_name', false);

        // Update question core fields (legacy columns remain untouched unless you choose)
        $data = [
            'QUESTION_NAME'  => $question_name,
            'QUESTION_MARKS' => $question_marks,
            'QUESTION_TYPE'  => $question_type,
            'MAX_SELECTIONS' => min(10, max(1, (int) $this->input->post('max_selections', true))),
            'MODIFIED_ON'    => date('Y-m-d H:i:s'),
        ];

        // Build options only if MCQ
        $options = [];
        if ($question_type === 1) {

            $option_texts = $this->input->post('option_text', true) ?: [];
            $option_marks = $this->input->post('option_marks', true) ?: [];
            $is_correct   = $this->input->post('is_correct'); // values are positions

            $correctSet = [];
            if (is_array($is_correct)) {
                foreach ($is_correct as $v) $correctSet[(int)$v] = true;
            }

            // validations
            $count = count($option_texts);
            if ($count < 2) {
                $this->session->set_flashdata('error', 'Please add at least 2 options.');
                redirect('edit-question/' . $question_id); return;
            }
            if ($count > 10) {
                $this->session->set_flashdata('error', 'Maximum 10 options allowed.');
                redirect('edit-question/' . $question_id); return;
            }
            if (count($correctSet) === 0) {
                $this->session->set_flashdata('error', 'Please select at least one correct option.');
                redirect('edit-question/' . $question_id); return;
            }

            for ($i = 0; $i < $count; $i++) {
                $text = trim($option_texts[$i] ?? '');
                if ($text === '') continue;

                $pos = $i + 1; // position mapping
                $marks = isset($option_marks[$i]) && $option_marks[$i] !== '' ? (float)$option_marks[$i] : 0;

                $options[] = [
                    'OPTION_TEXT'  => $text,
                    'IS_CORRECT'   => isset($correctSet[$pos]) ? 1 : 0,
                    'OPTION_MARKS' => $marks,
                    'SORT_ORDER'   => $pos
                ];
            }

            if (count($options) < 2) {
                $this->session->set_flashdata('error', 'Please provide at least 2 valid options.');
                redirect('edit-question/' . $question_id);
                return;
            }
        }

        $ok = $this->AdminConsoleModel->update_question_with_options($question_id, $data, $question_type, $options);

        if ($ok) {
            $this->session->set_flashdata('success', 'Question updated successfully.');
        } else {
            $this->session->set_flashdata('error', 'Failed to update question.');
        }

        redirect('questions');
    }

    redirect('questions');
}


    public function delete_question($question_id)
    {

        // Check if the question ID is provided
        if ($question_id) {
            // Call the model function to delete the question
            $this->AdminConsoleModel->delete_question($question_id);

            // Redirect to the question listing page or show a success message
            redirect('questions'); // Change this URL as needed
        } else {
            // If the question ID is not provided, you may want to handle it accordingly
            // For example, redirect to the question listing page with an error message
            redirect('questions'); // Change this URL as needed
        }
    }

    public function save_question()
    {
        // Retrieve form data using $this->input->post('field_name');
        $question_name = $this->input->post('question_name', false);
        $total_marks = $this->input->post('question_marks');
        $question_type = $this->input->post('question_type');
        $question_group = $this->input->post('question_group');

        // Save the data to the database using your model
        $data = array(
            'QUESTION_NAME' => $question_name,
            'QUESTION_MARKS' => $total_marks,
            'QUESTION_TYPE' => $question_type,
            'QUESTION_GROUP' => $question_group
        );

        $this->AdminConsoleModel->save_question($data);

        redirect('questions');
    }



    public function getAllTests()
    {
        $this->load_test_admin_schema();
        $data['tests'] = $this->AdminConsoleModel->get_tests();

        $this->load->view('test_listing', $data);
    }


    public function getAllTestsReports()
    {
        $this->load_test_admin_schema();
        $data['tests'] = $this->AdminConsoleModel->get_tests_reports();

        // echo "<pre>";
        // print_r(  $data['tests'] );die;

        $this->load->view('test_reports_listings', $data);
    }

    public function adminTestReport($test_id, $user_id)
{
    $test_id = (int)$test_id;
    $user_id = (int)$user_id;

    // Fetch all attempts for this user+test
    $data['attempts'] = $this->AdminConsoleModel->get_attempts_by_test_user($test_id, $user_id);

    if (empty($data['attempts'])) {
        show_error('No attempts found for this user and test.', 404);
        return;
    }

    // Header info
    $first = $data['attempts'][0];
    $data['test_id']   = $test_id;
    $data['user_id']   = $user_id;
    $data['test_name'] = $first->TEST_NAME ?? '';
    $data['user_name'] = $first->USER_NAME ?? '';
    $data['test_type'] = (int)($first->TEST_TYPE ?? 0);

    $this->load->view('admin_test_attempts_list', $data);
}



    public function getAllTestsAllocation()
    {
        $this->load_test_admin_schema();
        $user_id = (int) $this->uri->segment(2);
        $data['user_id'] = $user_id;
        $data['user'] = $this->AdminConsoleModel->get_user_by_id($user_id);
        $data['tests'] = $this->AdminConsoleModel->get_userassigned_tests($user_id);

        $this->load->view('test_allocation_listing', $data);
    }

    public function addTest()
    {
        $this->load->view('add_test');
    }

    public function editTest()
    {
        $test_id = $this->uri->segment(2);

        $this->load_test_admin_schema();
        $data['testData'] = $this->AdminConsoleModel->get_test_details($test_id);
        // echo "<pre>";
        // print_r(   $data['testData']);die;

        $this->load->view('edit_test_page', $data);
    }


    public function save_test()
    {
        // Retrieve form data using $this->input->post('field_name');
        $test_name = $this->input->post('test_title');
        $total_marks = $this->input->post('total_marks');
        $total_questions = $this->input->post('total_questions');
        $question_type = $this->input->post('question_type');
        $start_date = $this->input->post('start_date');
        $end_date = $this->input->post('end_date');
        $test_type = $this->input->post('test_type');
        $test_instructions = $this->input->post('test_instructions', false);

        $this->load_test_admin_schema();

        $data = array(
            'TEST_NAME' => $test_name,
            'TOTAL_QUESTIONS' => $total_questions,
            'TOTAL_MARKS' => $total_marks,
            'TEST_START_DATE' => $start_date,
            'END_DATE' => $end_date,
            'TEST_TYPE' => $test_type,
            'TEST_INSTRUCTIONS' => $test_instructions,
            'RESUME_AVAILABLE' => $this->input->post('resume_available') ? 1 : 0,
            'REATTEMPT_AVAILABLE' => $this->input->post('reattempt_available') ? 1 : 0,
            'USE_SECTIONS' => $this->input->post('use_sections') ? 1 : 0,
        );

        $this->AdminConsoleModel->save_test($data);

        redirect('test');
    }

    public function update_test()
    {
        // Retrieve form data using $this->input->post('field_name');
        $test_name = $this->input->post('test_title');
        $total_marks = $this->input->post('total_marks');
        $total_questions = $this->input->post('total_questions');
        $question_type = $this->input->post('question_type');
        $start_date = $this->input->post('start_date');
        $end_date = $this->input->post('end_date');
        $test_type = $this->input->post('test_type');
        $test_instructions = $this->input->post('test_instructions', false);

        $this->load_test_admin_schema();

        $data = array(
            'TEST_NAME' => $test_name,
            'TOTAL_QUESTIONS' => $total_questions,
            'TOTAL_MARKS' => $total_marks,
            'TEST_START_DATE' => $start_date,
            'END_DATE' => $end_date,
            'TEST_TYPE' => $test_type,
            'TEST_INSTRUCTIONS' => $test_instructions,
            'RESUME_AVAILABLE' => $this->input->post('resume_available') ? 1 : 0,
            'REATTEMPT_AVAILABLE' => $this->input->post('reattempt_available') ? 1 : 0,
            'USE_SECTIONS' => $this->input->post('use_sections') ? 1 : 0,
        );
        $test_id =  $this->input->post('test_id');
        $this->AdminConsoleModel->update_test_details($data, $test_id);

        redirect('test');
    }

    public function manageTestSections($test_id = null)
    {
        $test_id = (int) ($test_id ?: $this->uri->segment(2));
        if ($test_id <= 0) {
            show_404();
        }
        $this->load_test_admin_schema();

        $data['test_id'] = $test_id;
        $data['test'] = $this->AdminConsoleModel->get_test_details($test_id);
        $data['sections'] = $this->AdminConsoleModel->get_test_sections($test_id);
        $data['mapped_questions'] = [];
        $data['assignment_count'] = $this->AdminConsoleModel->count_test_mapped_questions($test_id);

        $this->load->view('admin/manage_test_sections', $data);
    }

    /** JSON list for section assignment table (prevents 504 from huge HTML pages). */
    public function sectionAssignmentsJson($test_id = null)
    {
        if (!$this->session->userdata('logged_in')) {
            $this->output->set_status_header(401)->set_content_type('application/json')
                ->set_output(json_encode(['ok' => false, 'error' => 'Unauthorized']));
            return;
        }

        $test_id = (int) ($test_id ?: $this->uri->segment(2));
        if ($test_id <= 0) {
            $this->output->set_status_header(400)->set_content_type('application/json')
                ->set_output(json_encode(['ok' => false, 'error' => 'Invalid test']));
            return;
        }
        $this->load_test_admin_schema();
        $rows = $this->AdminConsoleModel->get_test_section_assignments_light($test_id);
        $sections = $this->AdminConsoleModel->get_test_sections($test_id);
        $sectionIndexById = [];
        foreach ($sections as $i => $s) {
            $sectionIndexById[(int) $s['SECTION_ID']] = $i;
        }
        foreach ($rows as &$r) {
            $sid = $r['section_id'];
            $r['section_index'] = ($sid !== null && isset($sectionIndexById[$sid]))
                ? $sectionIndexById[$sid]
                : '';
        }
        unset($r);
        $this->output->set_content_type('application/json')->set_output(json_encode([
            'ok'    => true,
            'rows'  => $rows,
            'count' => count($rows),
        ]));
    }

    public function saveTestSectionConfig()
    {
        $test_id = (int) $this->input->post('test_id');
        if ($test_id <= 0) {
            redirect('test');
        }

        $this->load_test_admin_schema();

        $sectionsJson = $this->input->post('sections_json');
        $assignJson = $this->input->post('assignments_json');
        $sections = json_decode($sectionsJson ?: '[]', true);
        $assignments = json_decode($assignJson ?: '[]', true);
        if (!is_array($sections)) {
            $sections = [];
        }
        if (!is_array($assignments)) {
            $assignments = [];
        }

        $this->AdminConsoleModel->sync_test_sections($test_id, $sections);
        $ordered = $this->AdminConsoleModel->get_test_sections($test_id);
        $idByIndex = [];
        foreach ($ordered as $i => $s) {
            $idByIndex[$i] = (int) $s['SECTION_ID'];
        }
        $normalized = [];
        foreach ($assignments as $row) {
            $mappingId = (int) ($row['mapping_id'] ?? 0);
            if ($mappingId <= 0) {
                continue;
            }
            $idx = $row['section_index'] ?? $row['section_id'] ?? '';
            $sectionId = null;
            if ($idx !== '' && $idx !== null && is_numeric($idx)) {
                $sectionId = $idByIndex[(int) $idx] ?? null;
            }
            $normalized[] = ['mapping_id' => $mappingId, 'section_id' => $sectionId];
        }
        $this->AdminConsoleModel->update_test_question_sections($test_id, $normalized);

        $this->session->set_flashdata('success', 'Sections and question assignments saved.');
        redirect('test-sections/' . $test_id);
    }

    public function questionsList()
    {
        $this->load_test_admin_schema();
        $data['test_id'] = null;
        $data['test'] = null;
        $data['questions'] = [];
        $data['questions_ajax'] = true;
        $data['question_groups'] = $this->AdminConsoleModel->get_distinct_question_groups();

        $this->load->view('add-test-question', $data);
    }

    public function questionsListTest()
    {
        $this->load_test_admin_schema();
        $test_id = (int) $this->uri->segment(2);
        $data['test_id'] = $test_id;
        $data['test'] = $this->AdminConsoleModel->get_test_details($test_id);
        $data['questions'] = [];
        $data['questions_ajax'] = true;
        $data['question_groups'] = $this->AdminConsoleModel->get_distinct_question_groups();

        $this->load->view('add-test-question', $data);
    }



    public function addQuestionTest()
    {
        $question_id = (int) $this->input->post('question_id');
        $test_id = (int) $this->input->post('test_id');

        $data = [
            'QUESTION_ID' => $question_id,
            'TEST_ID'     => $test_id,
        ];

        $add_question = $this->AdminConsoleModel->save_test_questing_mapping($data);

        if ($add_question) {
            echo 'Added Question in test';
        } else {
            $this->output->set_status_header(409);
            echo 'Question already in test or invalid.';
        }
    }

    public function addQuestionTestBulk()
    {
        $test_id = (int) $this->input->post('test_id');
        $question_ids = $this->input->post('question_ids');
        if (!is_array($question_ids)) {
            $question_ids = [];
        }

        $result = $this->AdminConsoleModel->save_test_question_mappings_bulk($test_id, $question_ids);
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($result));
    }


    public function testAllocation()
    {
        $this->load_test_admin_schema();
        $data['users'] = $this->AdminConsoleModel->get_users_for_test_allocation();
        $this->load->view('test_user_allocation', $data);
    }

    /** Server-side question bank for admin DataTables (add-to-test + question listing). */
    public function testQuestionsDatatable()
    {
        $this->load_test_admin_schema();
        $payload = $this->input->post(null, true);
        if (empty($payload)) {
            $payload = $this->input->get(null, true) ?: [];
        }
        $result = $this->AdminConsoleModel->admin_questions_datatable($payload);
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($result));
    }

    protected function load_test_admin_schema()
    {
        $this->load->helper('test_schema_cache');
        ensure_test_admin_schema_cached($this->db);
    }

    public function testEval()
{
    $test_id = $this->uri->segment(2);
    $data['user_data'] = $this->AdminConsoleModel->getTestResponses($test_id);

    $response_id = (int)$test_id;
    if (!empty($data['user_data'])) {
        $response_id = (int)($data['user_data']['ID'] ?? $data['user_data']['id'] ?? $response_id);
    }
    $data['response_id'] = $response_id;
    $data['eval_submit_url'] = base_url('submit-test-eval/' . $response_id);

    if (empty($data['user_data']) || !isset($data['user_data']['TEST_TYPE'])) {
        $data['user_response'] = $data['user_data'];
        $this->load->view('test_eval', $data);
        return;
    }

    $testType = (int)$data['user_data']['TEST_TYPE'];

    // Decode user responses (supports both formats: plain array OR {responses:[...]})
    $payload = !empty($data['user_data']['USER_RESPONSE'])
        ? json_decode($data['user_data']['USER_RESPONSE'], true)
        : [];

    $responses = [];
    if (is_array($payload) && isset($payload['responses']) && is_array($payload['responses'])) {
        $responses = $payload['responses'];
    } elseif (is_array($payload)) {
        $responses = $payload;
    }

    // =========================
    // TYPE 1 Test (Most/Least) (same as before)
    // =========================
    if ($testType === 1) {
        $this->load->helper('test_report_pdf');
        $disc = test_report_disc_pdf_data($data['user_data']);

        $most_likely_counts = $disc['most_likely_counts'];
        $least_likely_counts = $disc['least_likely_counts'];
        $responses = $disc['responses'];

        $allKeys = ['option_1', 'option_2', 'option_3', 'option_4'];
        $mostVals = [];
        $leastVals = [];
        foreach ($allKeys as $k) {
            $mostVals[]  = (int)($most_likely_counts[$k] ?? 0);
            $leastVals[] = (int)($least_likely_counts[$k] ?? 0);
        }

        $data['options_json']        = json_encode($allKeys);
        $data['most_likely_json']    = json_encode($mostVals);
        $data['least_likely_json']   = json_encode($leastVals);
        $data['most_likely_counts']  = $most_likely_counts;
        $data['least_likely_counts'] = $least_likely_counts;
        $data['responses']           = $responses;

        $this->load->view('mcq_test_report', $data);
        return;
    }

    // =========================
    // TYPE 2 Subjective (same as before)
    // =========================
    if ($testType === 2) {

        $questionIds = [];
        foreach ($responses as $resp) {
            if (!empty($resp['question']['QUESTION_ID'])) {
                $questionIds[] = $resp['question']['QUESTION_ID'];
            }
        }

        if (!empty($questionIds)) {
            $this->db->select('QUESTION_ID, QUESTION_NAME, QUESTION_MARKS');
            $this->db->where_in('QUESTION_ID', $questionIds);
            $query = $this->db->get('TEST_SERIES_QUESTIONS');

            if ($query && $query->num_rows() > 0) {
                $questions = $query->result_array();
                $totalQuestions = count($questions);
                $totalMarks = array_sum(array_column($questions, 'QUESTION_MARKS'));

                $questionsById = [];
                foreach ($questions as $q) {
                    $questionsById[$q['QUESTION_ID']] = $q;
                }
            } else {
                $questions = [];
                $questionsById = [];
                $totalQuestions = 0;
                $totalMarks = 0;
            }
        } else {
            $questions = [];
            $questionsById = [];
            $totalQuestions = 0;
            $totalMarks = 0;
        }

        $data['questions']        = $questions;
        $data['questions_by_id']  = $questionsById;
        $data['total_questions']  = $totalQuestions;
        $data['total_marks']      = $totalMarks;
        $data['user_response']    = $data['user_data'];

        $this->load->view('test_eval', $data);
        return;
    }

    // ==========================================
    // TYPE 3 MCQ correct/wrong (keep your existing updated logic)
    // ==========================================
    if ($testType === 3) {
        // (keep your existing TYPE 3 code here exactly as you already have)
        // ...
    }

    // ==========================================
    // TYPE 4 (BRS) - UPDATED according to the image scoring
    // Reverse scored: Q2, Q4, Q6
    // ==========================================
    if ($testType === 4) {

        // Reverse scored items in BRS
        $reverseQNumbers = [2, 4, 6];

        // Fetch question text
        $questionIds = array_values(array_unique(
            array_map('intval', array_filter(array_column($responses, 'question_id')))
        ));

        $questionsById = [];
        if ($questionIds) {
            $this->db->select('QUESTION_ID, QUESTION_NAME');
            $this->db->where_in('QUESTION_ID', $questionIds);
            foreach ($this->db->get('TEST_SERIES_QUESTIONS')->result_array() as $row) {
                $questionsById[(int)$row['QUESTION_ID']] = $row;
            }
        }

        // Fetch option text (new options table)
        $optionsByQid = [];
        if ($questionIds) {
            $this->db->select('QUESTION_ID, OPTION_TEXT, SORT_ORDER');
            $this->db->where_in('QUESTION_ID', $questionIds);
            $this->db->order_by('QUESTION_ID', 'ASC');
            $this->db->order_by('SORT_ORDER', 'ASC');
            $optRows = $this->db->get('TEST_SERIES_QUESTION_OPTIONS')->result_array();

            foreach ($optRows as $o) {
                $qid = (int)$o['QUESTION_ID'];
                $key = 'option_' . (int)$o['SORT_ORDER'];
                $optionsByQid[$qid][$key] = (string)($o['OPTION_TEXT'] ?? '');
            }
        }

        $attempted = 0;
        $totalMarksGained = 0;
        $analysis = [];

        foreach ($responses as $r) {
            $qid = isset($r['question_id']) ? (int)$r['question_id'] : 0;
            if (!$qid || !isset($questionsById[$qid])) continue;

            $selectedKey = (string)($r['selected_option'] ?? '');
            if ($selectedKey === '') continue;

            // Extract selected option number from "option_4" => 4
            $selectedN = (int)str_replace('option_', '', $selectedKey);
            if ($selectedN < 1 || $selectedN > 5) {
                // out of expected range for BRS
                $selectedN = 0;
            }

            $qText = (string)$questionsById[$qid]['QUESTION_NAME'];

            // Detect Q number from your label: [Q-2 For BRS]
            $qNumber = 0;
            if (preg_match('/\[Q-(\d+)\s*For\s*BRS\]/i', $qText, $m)) {
                $qNumber = (int)$m[1];
            }

            $isReverse = in_array($qNumber, $reverseQNumbers, true);

            // Scoring rule from image:
            // normal: 1->1,2->2,3->3,4->4,5->5
            // reverse: 1->5,2->4,3->3,4->2,5->1  == (6 - n)
            $marks = 0;
            if ($selectedN > 0) {
                $marks = $isReverse ? (6 - $selectedN) : $selectedN;
            }

            $attempted++;
            $totalMarksGained += $marks;

            $yourAnswerText = $optionsByQid[$qid][$selectedKey] ?? $selectedKey;

            $analysis[] = [
                'question_id'   => $qid,
                'question_text' => $qText,
                'your_answer'   => $yourAnswerText,
                'answer_key'    => $selectedKey,
                'marks'         => $marks,
                'reverse_scored'=> $isReverse ? 1 : 0,
                'time_spent'    => isset($r['time_spent']) ? (int)$r['time_spent'] : 0,
            ];
        }

        // Total questions = from test OR fallback to attempted
        $totalQuestions = !empty($data['user_data']['TOTAL_QUESTIONS'])
            ? (int)$data['user_data']['TOTAL_QUESTIONS']
            : max(1, $attempted);

        // Average score (final BRS score)
        $userScore = $totalQuestions > 0 ? ($totalMarksGained / $totalQuestions) : 0;
        $userScore = round($userScore, 2);

        // Interpretation (from image)
        $interpretation = 'Low resilience';
        if ($userScore >= 4.31) {
            $interpretation = 'High resilience';
        } elseif ($userScore >= 3.00) {
            $interpretation = 'Normal resilience';
        }

        $data['attempted']          = $attempted;
        $data['total_marks_gained'] = $totalMarksGained;
        $data['user_score']         = $userScore;
        $data['interpretation']     = $interpretation;
        $data['question_analysis']  = $analysis;

        $data['brs_table'] = [
            ['range' => '1.00 - 2.99', 'label' => 'Low resilience'],
            ['range' => '3.00 - 4.30', 'label' => 'Normal resilience'],
            ['range' => '4.31 - 5.00', 'label' => 'High resilience'],
        ];
        $data['show_brs_extras'] = true;

        $this->load->view('test_report_brs', $data);
        return;
    }

    // ==========================================
    // TYPE 5 - keep placeholder (you'll share calc later)
    // ==========================================
    // ==========================================
// TYPE 5 - NORMAL SCORING (1..10), same view, no avg, no interpretation table
// ==========================================
if ($testType === 5) {

    $questionIds = array_values(array_unique(
        array_map('intval', array_filter(array_column($responses, 'question_id')))
    ));

    // Fetch question text
    $questionsById = [];
    if ($questionIds) {
        $this->db->select('QUESTION_ID, QUESTION_NAME');
        $this->db->where_in('QUESTION_ID', $questionIds);
        foreach ($this->db->get('TEST_SERIES_QUESTIONS')->result_array() as $row) {
            $questionsById[(int)$row['QUESTION_ID']] = $row;
        }
    }

    // Fetch option text (new options table; supports up to 10)
    $optionsByQid = [];
    if ($questionIds) {
        $this->db->select('QUESTION_ID, OPTION_TEXT, SORT_ORDER');
        $this->db->where_in('QUESTION_ID', $questionIds);
        $this->db->order_by('QUESTION_ID', 'ASC');
        $this->db->order_by('SORT_ORDER', 'ASC');
        $optRows = $this->db->get('TEST_SERIES_QUESTION_OPTIONS')->result_array();

        foreach ($optRows as $o) {
            $qid = (int)$o['QUESTION_ID'];
            $key = 'option_' . (int)$o['SORT_ORDER'];
            $optionsByQid[$qid][$key] = (string)($o['OPTION_TEXT'] ?? '');
        }
    }

    $attempted = 0;
    $totalMarksGained = 0;
    $analysis = [];

    foreach ($responses as $r) {
        $qid = isset($r['question_id']) ? (int)$r['question_id'] : 0;
        if (!$qid || !isset($questionsById[$qid])) continue;

        $selectedKey = (string)($r['selected_option'] ?? '');
        if ($selectedKey === '') continue;

        // Extract selected option number from "option_7" => 7
        $selectedN = (int)str_replace('option_', '', $selectedKey);
        if ($selectedN < 1) $selectedN = 0;

        // NORMAL scoring: marks = option number (supports 1..10)
        $marks = $selectedN;

        $attempted++;
        $totalMarksGained += $marks;

        $yourAnswerText = $optionsByQid[$qid][$selectedKey] ?? $selectedKey;

        $analysis[] = [
            'question_id'    => $qid,
            'question_text'  => (string)$questionsById[$qid]['QUESTION_NAME'],
            'your_answer'    => $yourAnswerText,
            'answer_key'     => $selectedKey,
            'marks'          => $marks,
            'reverse_scored' => 0, // always no
            'time_spent'     => isset($r['time_spent']) ? (int)$r['time_spent'] : 0,
        ];
    }

    $data['attempted']          = $attempted;
    $data['total_marks_gained'] = $totalMarksGained;
    $data['question_analysis']  = $analysis;

    // ✅ Tell the view to hide BRS-only extras (avg + interpretation table)
    $data['show_brs_extras'] = false;

    // Use the SAME view
    $this->load->view('test_report_brs', $data);
    return;
}

    // ==========================================
    // TYPE 6 — Value test (Me / I don't care / Not me)
    // ==========================================
    if ($testType === 6) {
        $this->load->helper('test_report_pdf');
        $valueData = test_report_value_pdf_data($this, $data['user_data']);
        $data = array_merge($data, $valueData);
        $this->load->view('test_report_value', $data);
        return;
    }

    // === Other types
    $data['user_response'] = $data['user_data'];
    $this->load->view('test_eval', $data);
}

    

    /** Download PDF for test types 1, 4, 5 (admin; any user's attempt). */
    public function downloadTestReportPdf($response_id)
    {
        $this->load->model('User_test_model');
        $this->load->helper('test_report_pdf');

        $response_id = (int)$response_id;
        $row = $this->User_test_model->get_test_report_row_by_response_id_admin($response_id);
        if (empty($row)) {
            show_404();
        }

        $row = $this->AdminConsoleModel->normalize_test_user_response_row($row);
        $testType = (int)($row['TEST_TYPE'] ?? 0);
        $respId = (int)($row['ID'] ?? $response_id);
        $testId = (int)($row['TEST_ID'] ?? $row['test_id'] ?? 0);
        $filename = 'test_report_' . $testId . '_response_' . $respId . '.pdf';

        if ($testType === 1) {
            $data = test_report_disc_pdf_data($row);
            $html = $this->load->view('mcq_test_report_pdf', $data, true);
        } elseif (in_array($testType, [4, 5], true)) {
            $data = test_report_brs_pdf_data($this, $row);
            $html = $this->load->view('test_report_brs_pdf', $data, true);
        } elseif ($testType === 6) {
            $data = test_report_value_pdf_data($this, $row);
            $html = $this->load->view('test_report_value_pdf', $data, true);
        } else {
            show_error('PDF download is not available for this test type.', 400);
            return;
        }

        test_report_stream_pdf($html, $filename);
    }

    /** Value Test: download the one-page results sheet (Date, Name, check-in answers, level table). */
    public function downloadValueResultsSheetPdf($response_id)
    {
        $this->load->model('User_test_model');
        $this->load->helper('test_report_pdf');

        $response_id = (int)$response_id;
        $row = $this->User_test_model->get_test_report_row_by_response_id_admin($response_id);
        if (empty($row)) {
            show_404();
        }
        $row = $this->AdminConsoleModel->normalize_test_user_response_row($row);
        if ((int)($row['TEST_TYPE'] ?? 0) !== 6) {
            show_error('The results sheet is only available for Value Tests.', 400);
            return;
        }

        $html = $this->load->view('user_test_report_value_pdf', value_test_results_sheet_data($this, $row), true);
        $filename = 'results_sheet_' . (int)($row['TEST_ID'] ?? 0) . '_response_' . (int)($row['ID'] ?? $response_id) . '.pdf';
        test_report_stream_pdf($html, $filename);
    }

    /** Mark auto-scored attempts (BRS / scale tests) as evaluated from admin report. */
    public function submitTestEval($response_id)
    {
        $this->load->model('User_test_model');
        $response_id = (int)$response_id;
        $ok = $this->User_test_model->mark_evaluated($response_id);

        if ($ok) {
            $this->session->set_flashdata('success', 'Test marked as evaluated.');
        } else {
            $this->session->set_flashdata('error', 'Could not mark as evaluated.');
        }

        redirect('eval/' . $response_id);
    }

    public function saveUserTestEval()
    {
        $data['MARKS_DATA'] = json_encode($this->input->post('marksData'));
        $data['MARKS_OBTAINED'] = $this->input->post('totalMarks');
        $data['TOTAL_MARKS']  = $this->input->post('totalTestMarks');
        $data['ID']  = $this->input->post('response_id');
        $data['IS_EVAL']  = 1;
        // $data['USER_ID']  = $this->input->post('userId');
        // $data['TEST_ID'] = $this->input->post('testId');

        // print_r($data);die;

        $save_test_eval_data = $this->AdminConsoleModel->update_user_test_eval($data);

        if ($save_test_eval_data) {
            echo "Done";
        }




        // Process the data as needed, update the database, etc.

        // You can return a response if needed
        // echo json_encode(['success' => true]);
    }


    public function addTestUser()
    {
        $test_id = (int) $this->input->post('test_id');
        $user_id = (int) $this->input->post('user_id');

        $data = [
            'TEST_ID' => $test_id,
            'USER_ID' => $user_id,
        ];

        $add_test = $this->AdminConsoleModel->save_test_user_mapping($data);

        if ($add_test) {
            echo 'Assigned test to user';
        } else {
            $this->output->set_status_header(409);
            echo 'Test already assigned or invalid.';
        }
    }

    public function addTestUserBulk()
    {
        $user_id = (int) $this->input->post('user_id');
        $test_ids = $this->input->post('test_ids');
        if (!is_array($test_ids)) {
            $test_ids = [];
        }

        $result = $this->AdminConsoleModel->save_test_user_mappings_bulk($user_id, $test_ids);
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($result));
    }

    public function removeTestUser()
    {

        $mapping_id = $this->input->post('mapping_id');
        $user_id = $this->input->post('user_id');
        $is_removed = $this->input->post('is_removed');

        // Save the data to the database using your model
        $data = array(
            'MAPPING_ID' => $mapping_id,
            'USER_ID' => $user_id,
        );

        //  print_r($data);die;
        $remove_test = $this->AdminConsoleModel->remove_user_test_mapping($mapping_id, $is_removed);

        if ($remove_test) {
            echo "Removed test to user";
        }

        // redirect('test');
    }

    public function deleteTest()
    {
        // Get the test_id from the POST data
        $test_id = $this->input->post('test_id');

        // Call the model function to update the is_del column
        $result = $this->AdminConsoleModel->delete_test($test_id);

        // Send response back to the AJAX call
        echo json_encode($result);
    }


    public function myProfile()
    {
        if ($this->session->userdata('logged_in')) {
            // print_r($_SESSION);die;
            $email = $this->session->userdata('user')['EMAIL'];
            $data['user_data'] = $this->User_Model->get_user_by_email($email);
            $this->load->view('my_profile', $data);
        } else {
            redirect('/login');
        }
    }

    public function helpSupport()
    {

        $this->load->view('help_support');
    }

    public function userLogin()
    {

        if (!$this->session->userdata('logged_in')) {
            $this->load->view('login_page');
        } else {
            redirect('admin');
        }
    }

    public function login()
    {
        try {
            $email = $this->input->post('email');
            $password = $this->input->post('password');
    
            $user = $this->User_Model->get_user_by_email($email);
    
            if (!$user || ($password != $user['PASSWORD'])) {
                throw new \Exception('Invalid email or password');
            }
    
            // Permissions
            $permissions = [];
            $permissionsData = $this->Permission_Model->get_user_permissions($user['USER_ID']);
            if (is_array($permissionsData) && !empty($permissionsData)) {
                $permissions = $permissionsData;
            }
    
            $permissionIDs = [];
            if (is_array($permissions) && !empty($permissions)) {
                foreach ($permissions as $permission) {
                    $permissionIDs[] = $permission['PERMISSION_ID'];
                }
            }
            $permissionIDs = array_unique($permissionIDs);
            $permission_mappings = $this->Permission_Model->getPermissions($permissionIDs);
    
            // Role permissions
            $rolepermissionsData = $this->Permission_Model->get_role_permissions($user['USERS_TYPE_ID']);
    
         
    
            // Session auth data
            $this->session->set_userdata('logged_in', true);
            $this->session->set_userdata('user', $user);
            $this->session->set_userdata('permissions', $rolepermissionsData['permission_ids'] ?? []);
            $this->session->set_flashdata('login_error', null);
    
            // (Optional) fix a possible typo from /dashbaord -> /dashboard
            redirect('/dashbaord');
        } catch (\Exception $e) {
            $this->session->set_flashdata('login_error', $e->getMessage());
            redirect('login');
        }
    }
    


    public function logout()
    {
        $this->session->unset_userdata('user');
        $this->session->unset_userdata('permissions');
        $this->session->unset_userdata('logged_in');
        $this->session->sess_destroy();
        redirect('login');
    }



    public function register()
    {
        $email = $this->input->get('email');
        $username = $this->input->get('username');
        $password = $this->input->get('password');
        $confirm_password = $this->input->get('confirm_password');
        try {
            $db_insert = $this->User_Model->save($this->input);
            $user = $this->User_Model->find($db_insert);
            $permissions = $this->Permission_Model->get_user_permissions($db_insert);
            $this->session->set_userdata('logged_in', true);
            $this->session->set_userdata('user', $user);
            $this->session->set_userdata('permissions', $permissions);
            $this->session->set_flashdata('success_message', 'You are successfully registered!');
            redirect('dashboard');
        } catch (\Exception $e) {
            redirect('error');
        }
    }

    public function userRegister()
    {
        if (!$this->session->userdata('logged_in')) {
            $this->load->view('register_page');
        } else {
            redirect('admin');
        }
    }

    public function underMaintenance()
    {
        $this->load->view('pop-up-modal');
    }

    public function setRedirectUrl()
    {
        $url = $this->input->post('url');
        $this->session->set_userdata('redirect_url', $url);
    }
}
