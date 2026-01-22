<?php
defined('BASEPATH') or exit('No direct script access allowed');

date_default_timezone_set('Asia/Riyadh');
class Home extends CI_Controller
{

    public function __construct()
    {
        parent::__construct();
        $this->load->library('form_validation');
        $this->load->helper(array('form', 'url'));
        $this->load->library('session');
        $this->load->helper('captcha');
        $this->load->library('excel');
        $this->load->model('Default_model');
        $this->load->library('pdf');
    }

    public function task_dashboard()
    {
        $rdata = [];
        $rdata['pagetitle'] = 'Dashboard';

        // 1. Count All Tasks
        $rdata['count_all'] = count($this->Default_model->get_specific_columns('tbl_tasks', 'id', ['status' => 0]));

        // 2. Count Pending (task_status = 0)
        $rdata['count_pending'] = count($this->Default_model->get_specific_columns(
            'tbl_tasks',
            'id',
            ['task_status' => 0, 'status' => 0]
        ));
        // 3. Count Started (task_status = 1)
        $rdata['count_started'] = count($this->Default_model->get_specific_columns(
            'tbl_tasks',
            'id',
            ['task_status' => 1, 'status' => 0]
        ));
        // 4. Count Completed (task_status = 2)
        $rdata['count_completed'] = count($this->Default_model->get_specific_columns(
            'tbl_tasks',
            'id',
            ['task_status' => 2, 'status' => 0]
        ));

        // 5. Count Urgent (Due within next 24 hours, and still pending)
        // 1. Get today's date and the date 24 hours from now
        $today = date('Y-m-d');
        $next_24h = date('Y-m-d', strtotime('+1 day'));

        // 2. Prepare Conditions
        // We want tasks that are:
        // - Not completed (status 0 or 1)
        // - Due date is LESS THAN OR EQUAL TO tomorrow (includes today and overdue)
        $urgent_conditions = [
            'task_status'    => 0,            // Not completed
            'due_date <='    => $next_24h,    // Everything due from now until tomorrow night
            'status'         => 0             // Assuming 0 is 'Active' record in your tbl_tasks
        ];

        $rdata['count_urgent'] = count($this->Default_model->get_specific_columns(
            'tbl_tasks',
            'id',
            $urgent_conditions
        ));
        // Pass data to the view
        $this->load->view('addon/task_dashboard', $rdata);
    }
    public function create_task()
    {
        // This simply loads the premium creation page
        $this->load->view('addon/add_task');
    }
    public function save_task()
    {
        $rdata = [];
        $sdata = [];
        $ndata = [];
        $rdata['pagetitle'] = 'Add Task';
        $due_date = $this->input->post('due_date');
        $today = date('Y-m-d');

        // Validation Check
        if ($due_date < $today) {
            // Option A: Redirect back with an error (if you use flashdata)
            // $this->session->set_flashdata('error', 'Past dates are not allowed.');
            redirect('home/create_task');
            return;
        }
        $data = [
            'task'     => $this->input->post('task_name'),
            'description'   => $this->input->post('description'),
            'due_date'      => $due_date,
            'priority'      => $this->input->post('priority'),
            'status'        => 0, // 0 = Pending
            'added_by'    => $this->session->userdata('user_id') ?? 1,
            'ip_address'  => $this->input->ip_address() ?? 1,
            'date_time'    => date('Y-m-d H:i:s'),
        ];
        $inserted = $this->Default_model->insert_to_tb('tbl_tasks', $data);
        $rdata['inserted'] = $inserted;
        if ($inserted) {
            return redirect('home/tasks');
        } else {
            return redirect('home/task_dashboard');
        }
    }
    public function tasks()
    {
        $rdata = [];
        $rdata['pagetitle'] = 'Task Inventory';

        // 1. Capture Form Inputs
        $search   = trim($this->input->get('search'));
        $due_date = trim($this->input->get('due_date'));
        $status   = $this->input->get('status') ?? 0;   // Don't default here, handle below
        $priority = $this->input->get('priority');
        $sort     = $this->input->get('sort') ?? 'due_date';

        // 2. Initial page load logic: Default to Pending (0)
        if ($status === null) {
            $status = 0;
        }

        // 3. Prepare Conditions Array
        $conditions = [];

        // Always filter for Active records (status 0 in your table schema)
        $conditions['status'] = 0;

        // Status Filter: Only apply if NOT 'all'
        if ($status !== 'all' && $status !== '') {
            $conditions['task_status'] = (int)$status;
        }

        // Priority Filter: Only apply if NOT 'all'
        if ($priority !== 'all' && $priority !== null && $priority !== '') {
            $conditions['priority'] = (int)$priority;
        }

        // Date Filter
        if (!empty($due_date)) {
            $conditions['due_date'] = $due_date;
        }

        // Search Logic
        if (!empty($search)) {
            // Ensure column name matches 'task' as per your schema
            $conditions["(task LIKE '%$search%' OR description LIKE '%$search%')"] = NULL;
        }

        // 4. Handle Dynamic Sorting
        $orderBy = [];
        if ($sort === 'task') {
            $orderBy = ['task' => 'ASC'];
        } elseif ($sort === 'priority') {
            $orderBy = ['priority' => 'DESC']; // High (2) to Low (0)
        } else {
            $orderBy = ['due_date' => 'ASC'];
        }

        // 5. Fetch Data
        $rdata['tasks'] = $this->Default_model->getJoinedDataPagination(
            'tbl_tasks',
            [],
            '*',
            $conditions,
            'array',
            '',
            $orderBy
        );

        // 6. Pass data back to view
        $rdata['filters'] = [
            'search'   => $search,
            'due_date' => $due_date,
            'status'   => $status,
            'priority' => $priority,
            'sort'     => $sort
        ];

        $this->load->view('addon/task_list', $rdata);
    }
    public function update_task_status()
    {
        // Get the data
        $id = $this->input->post('id');
        $status = $this->input->post('status');

        // Force it to return JSON even if things go wrong
        header('Content-Type: application/json');

        try {
            $result = $this->Default_model->update_record('tbl_tasks', ['task_status' => $status], ['id' => $id]);
            echo json_encode(['success' => $result]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }
}
