<?php
if (!class_exists('DBConnection')) {
	require_once(__DIR__ . '/../config.php');
	require_once(__DIR__ . '/DBConnection.php');
}

class SystemSettings extends DBConnection {
	public function __construct() {
		parent::__construct();
	}

	function check_connection() {
		return ($this->conn instanceof mysqli && !$this->conn->connect_errno) ? $this->conn : false;
	}

	function load_system_info() {
		if (!$this->conn || !($this->conn instanceof mysqli) || $this->conn->connect_errno || $this->serverConnectedOnly) {
			unset($_SESSION['system_info']);
			return false;
		}
		// Ensure this database actually belongs to ID Generator (has generated_id table),
		// preventing stale/foreign system_info (e.g. another app sharing defaultdb) from loading.
		$chk = @$this->conn->query("SHOW TABLES LIKE 'generated_id'");
		if (!$chk || !($chk instanceof mysqli_result) || $chk->num_rows === 0) {
			unset($_SESSION['system_info']);
			return false;
		}
		$sql = "SELECT * FROM system_info";
		$qry = @$this->conn->query($sql);
		if ($qry && $qry instanceof mysqli_result) {
			$_SESSION['system_info'] = array();
			while ($row = $qry->fetch_assoc()) {
				$_SESSION['system_info'][$row['meta_field']] = $row['meta_value'];
			}
			return true;
		}
		return false;
	}

	function update_system_info() {
		if (!$this->conn || !($this->conn instanceof mysqli) || $this->conn->connect_errno) {
			return false;
		}
		$sql = "SELECT * FROM system_info";
		$qry = @$this->conn->query($sql);
		if ($qry && $qry instanceof mysqli_result) {
			while ($row = $qry->fetch_assoc()) {
				if (isset($_SESSION['system_info'][$row['meta_field']])) {
					unset($_SESSION['system_info'][$row['meta_field']]);
				}
				$_SESSION['system_info'][$row['meta_field']] = $row['meta_value'];
			}
			return true;
		}
		return false;
	}

	function update_settings_info() {
		if (!$this->conn || !($this->conn instanceof mysqli)) {
			return false;
		}
		foreach ($_POST as $key => $value) {
			if (!in_array($key, array("about_us", "privacy_policy"))) {
				$keyEsc = $this->conn->real_escape_string($key);
				$valEsc = $this->conn->real_escape_string(str_replace("'", "&apos;", $value));
				if (isset($_SESSION['system_info'][$key])) {
					$this->conn->query("UPDATE system_info set meta_value = '{$valEsc}' where meta_field = '{$keyEsc}' ");
				} else {
					$this->conn->query("INSERT into system_info set meta_value = '{$valEsc}', meta_field = '{$keyEsc}' ");
				}
			}
		}
		if (isset($_POST['about_us'])) {
			file_put_contents('../about.html', $_POST['about_us']);
		}
		if (isset($_POST['welcome_content'])) {
			file_put_contents('../welcome_content.html', $_POST['welcome_content']);
		}
		if (isset($_FILES['img']) && $_FILES['img']['tmp_name'] != '') {
			$fname = 'uploads/' . strtotime(date('y-m-d H:i')) . '_' . $_FILES['img']['name'];
			$move = move_uploaded_file($_FILES['img']['tmp_name'], '../' . $fname);
			if ($move) {
				$fnameEsc = $this->conn->real_escape_string($fname);
				if (isset($_SESSION['system_info']['logo'])) {
					$this->conn->query("UPDATE system_info set meta_value = '{$fnameEsc}' where meta_field = 'logo' ");
					if (is_file('../' . $_SESSION['system_info']['logo'])) unlink('../' . $_SESSION['system_info']['logo']);
				} else {
					$this->conn->query("INSERT into system_info set meta_value = '{$fnameEsc}',meta_field = 'logo' ");
				}
			}
		}
		if (isset($_FILES['cover']) && $_FILES['cover']['tmp_name'] != '') {
			$fname = 'uploads/' . strtotime(date('y-m-d H:i')) . '_' . $_FILES['cover']['name'];
			$move = move_uploaded_file($_FILES['cover']['tmp_name'], '../' . $fname);
			if ($move) {
				$fnameEsc = $this->conn->real_escape_string($fname);
				if (isset($_SESSION['system_info']['cover'])) {
					$this->conn->query("UPDATE system_info set meta_value = '{$fnameEsc}' where meta_field = 'cover' ");
					if (is_file('../' . $_SESSION['system_info']['cover'])) unlink('../' . $_SESSION['system_info']['cover']);
				} else {
					$this->conn->query("INSERT into system_info set meta_value = '{$fnameEsc}',meta_field = 'cover' ");
				}
			}
		}

		$update = $this->update_system_info();
		$flash = $this->set_flashdata('success', 'System Info Successfully Updated.');
		if ($update && $flash) {
			return true;
		}
		return false;
	}

	function set_userdata($field = '', $value = '') {
		if (!empty($field) && ($value !== '' && $value !== null)) {
			$_SESSION['userdata'][$field] = $value;
		}
	}

	function userdata($field = '') {
		if (!empty($field)) {
			if (isset($_SESSION['userdata'][$field]))
				return $_SESSION['userdata'][$field];
			else
				return null;
		} else {
			return false;
		}
	}

	function set_flashdata($flash = '', $value = '') {
		if (!empty($flash) && !empty($value)) {
			$_SESSION['flashdata'][$flash] = $value;
			return true;
		}
		return false;
	}

	function chk_flashdata($flash = '') {
		return isset($_SESSION['flashdata'][$flash]);
	}

	function flashdata($flash = '') {
		if (!empty($flash) && isset($_SESSION['flashdata'][$flash])) {
			$_tmp = $_SESSION['flashdata'][$flash];
			unset($_SESSION['flashdata']);
			return $_tmp;
		}
		return false;
	}

	function sess_des() {
		if (isset($_SESSION['userdata'])) {
			unset($_SESSION['userdata']);
			return true;
		}
		return true;
	}

	function info($field = '') {
		if (!empty($field)) {
			if (isset($_SESSION['system_info'][$field]))
				return $_SESSION['system_info'][$field];
			else
				return false;
		} else {
			return false;
		}
	}

	function set_info($field = '', $value = '') {
		if (!empty($field) && !empty($value)) {
			$_SESSION['system_info'][$field] = $value;
		}
	}
}

$_settings = new SystemSettings();
$_settings->load_system_info();
$action = !isset($_GET['f']) ? 'none' : strtolower($_GET['f']);
if ($action !== 'none') {
	$sysset = new SystemSettings();
	switch ($action) {
		case 'update_settings':
			echo $sysset->update_settings_info();
			break;
		default:
			break;
	}
}
?>
