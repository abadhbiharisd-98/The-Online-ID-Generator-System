<?php
require_once '../config.php';

class Login extends DBConnection {
	private $settings;

	public function __construct() {
		global $_settings;
		$this->settings = $_settings;

		parent::__construct();
		ini_set('display_errors', 0);
	}

	public function __destruct() {
		parent::__destruct();
	}

	public function index() {
		echo "<h1>Access Denied</h1> <a href='" . base_url . "'>Go Back.</a>";
	}

	public function login() {
		if (!$this->conn || !($this->conn instanceof mysqli)) {
			return json_encode(array('status' => 'failed', 'msg' => 'Database connection unavailable'));
		}
		$username = isset($_POST['username']) ? $this->conn->real_escape_string(trim($_POST['username'])) : '';
		$password = isset($_POST['password']) ? $_POST['password'] : '';
		$hashed   = md5($password);

		$qry = @$this->conn->query("SELECT * from users where username = '{$username}' and password = '{$hashed}' ");
		if ($qry && $qry instanceof mysqli_result && $qry->num_rows > 0) {
			$row = $qry->fetch_array();
			if (is_array($row)) {
				foreach ($row as $k => $v) {
					if (!is_numeric($k) && $k != 'password') {
						$this->settings->set_userdata($k, $v);
					}
				}
			}
			$this->settings->set_userdata('login_type', 1);
			return json_encode(array('status' => 'success'));
		} elseif ($this->conn->error) {
			return json_encode(array('status' => 'failed', 'msg' => $this->conn->error));
		} else {
			return json_encode(array('status' => 'incorrect'));
		}
	}

	public function logout() {
		if ($this->settings->sess_des()) {
			redirect('admin/login.php');
		}
	}

	function login_user() {
		if (!$this->conn || !($this->conn instanceof mysqli)) {
			return json_encode(array('status' => 'failed', '_error' => 'Database connection unavailable'));
		}
		$email    = isset($_POST['email']) ? $this->conn->real_escape_string(trim($_POST['email'])) : '';
		$password = isset($_POST['password']) ? $_POST['password'] : '';
		$hashed   = md5($password);

		$qry = @$this->conn->query("SELECT * from clients where email = '{$email}' and password = '{$hashed}' ");
		$resp = array();
		if ($qry && $qry instanceof mysqli_result && $qry->num_rows > 0) {
			$row = $qry->fetch_array();
			if (is_array($row)) {
				foreach ($row as $k => $v) {
					$this->settings->set_userdata($k, $v);
				}
			}
			$this->settings->set_userdata('login_type', 1);
			$resp['status'] = 'success';
		} else {
			$resp['status'] = 'incorrect';
		}
		if ($this->conn->error) {
			$resp['status'] = 'failed';
			$resp['_error'] = $this->conn->error;
		}
		return json_encode($resp);
	}
}

$action = !isset($_GET['f']) ? 'none' : strtolower($_GET['f']);
$auth = new Login();
switch ($action) {
	case 'login':
		echo $auth->login();
		break;
	case 'login_user':
		echo $auth->login_user();
		break;
	case 'logout':
		echo $auth->logout();
		break;
	default:
		echo $auth->index();
		break;
}
?>
