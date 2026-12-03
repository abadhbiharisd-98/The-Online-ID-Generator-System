<?php
require_once('../config.php');
Class Master extends DBConnection {
	private $settings;
	private $permitted_chars;
	public function __construct(){
		global $_settings;
		$this->settings = $_settings;
		$this->permitted_chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		parent::__construct();
	}
	public function __destruct(){
		parent::__destruct();
	}
	function capture_err(){
		if(!$this->conn->error)
			return false;
		else{
			$resp['status'] = 'failed';
			$resp['error'] = $this->conn->error;
			return json_encode($resp);
			exit;
		}
	}
	function ensure_image_data_column($table) {
		if (!$this->conn || !($this->conn instanceof mysqli)) {
			return false;
		}
		$tblEsc = $this->conn->real_escape_string($table);
		$chk = @$this->conn->query("SHOW COLUMNS FROM `{$tblEsc}` LIKE 'image_data'");
		if ($chk && $chk instanceof mysqli_result && $chk->num_rows > 0) {
			return true;
		}
		return (bool) @$this->conn->query("ALTER TABLE `{$tblEsc}` ADD COLUMN `image_data` LONGTEXT NULL");
	}
	function save_template(){
		if (!$this->conn || !($this->conn instanceof mysqli)) {
			return json_encode(array('status' => 'failed', 'error' => 'Database connection unavailable'));
		}
		$this->ensure_image_data_column('id_format');
		extract($_POST);
		$data = "";
		foreach($_POST as $k =>$v){
			if(in_array($k,array('name','width','height','template_code'))){
				if(!empty($data)) $data .=",";
				$v = $this->conn->real_escape_string(trim($v));
				$data .= " `{$k}`='{$v}' ";
			}
		}
		if(empty($id)){
			$sql = "INSERT INTO `id_format` set $data, `img_src` = '' ";
		}else{
			$id = $this->conn->real_escape_string($id);
			$sql = "UPDATE `id_format` set $data where id = '{$id}' ";
		}
		$save = $this->conn->query($sql);
		if ($err = $this->capture_err()) return $err;
		if($save){
			$tid = empty($id) ? $this->conn->insert_id : $id ;
			$img_src = 'uploads/templates/template_'.$tid.'.png';
			$parts = explode(',', isset($template_image) ? $template_image : '');
			$image_data_val = '';
			if (isset($parts[1])) {
				$decoded = base64_decode(str_replace(' ','+',$parts[1]));
				$img = @imagecreatefromstring($decoded);
				if ($img !== false) {
					$wPx = max(1, (int)round((float)($width ?? 2.5) * 96));
					$hPx = max(1, (int)round((float)($height ?? 3.5) * 96));
					$scaled = @imagescale($img, $wPx, $hPx);
					if ($scaled !== false) {
						$img = $scaled;
					}
					if (!is_dir(base_app.'uploads/templates')) {
						@mkdir(base_app.'uploads/templates', 0775, true);
					}
					imagepng($img,base_app.$img_src);
					if (is_file(base_app.$img_src)) {
						$image_data_val = 'data:image/png;base64,' . base64_encode(file_get_contents(base_app.$img_src));
					}
				}
			}
			$img_data_esc = $this->conn->real_escape_string($image_data_val);
			$this->conn->query("UPDATE `id_format` set `img_src` = '{$img_src}'".($image_data_val !== '' ? ", `image_data` = '{$img_data_esc}'" : "")." where id = '{$tid}' ");
			if ($err = $this->capture_err()) return $err;
			$resp['status'] = 'success';
			if(empty($id))
			$this->settings->set_flashdata('success',' ID Format Successfully saved.');
			else
			$this->settings->set_flashdata('success',' ID Format Successfully updated.');
		}else{
			$resp['status'] = 'failed';
		}
		
		return json_encode($resp);
	}
	function delete_template(){
		extract($_POST);
		$del = $this->conn->query("DELETE FROM `id_format` where id = '{$id}'");
		if($del){
			$resp['status'] = 'success';
			$this->settings->set_flashdata('success',"Template successfully deleted.");
			if(is_file(base_app.'uploads/templates/template_'.$id.'.png')){
				unlink(base_app.'uploads/templates/template_'.$id.'.png');
			}
		}else{
			$resp['status'] = 'failed';
			$resp['error'] = $this->conn->error;
		}
		return json_encode($resp);

	}
	function save_generate(){
		if (!$this->conn || !($this->conn instanceof mysqli)) {
			return json_encode(array('status' => 'failed', 'error' => 'Database connection unavailable'));
		}
		$this->ensure_image_data_column('generated_id');
		extract($_POST);
		$nameClean = preg_replace('/[^a-zA-Z0-9_-]/', '', isset($name) ? trim($name) : '');
		if ($nameClean === '') {
			return json_encode(array('status' => 'failed', 'msg' => 'Please enter a valid alphanumeric file name.'));
		}
		$_POST['name'] = $nameClean;
		$name = $nameClean;
		$data = "";
		foreach($_POST as $k =>$v){
			if(!in_array($k,array('id','id_ss'))){
				$v = $this->conn->real_escape_string(trim($v));
				if(!empty($data)) $data .=",";
				$data .= " `{$k}`='{$v}' ";
			}
		}
		$nameEsc = $this->conn->real_escape_string($name);
		$idInt = !empty($id) ? (int)$id : 0;
		$check_qry = @$this->conn->query("SELECT * FROM `generated_id` where `name` = '{$nameEsc}' ".($idInt > 0 ? " and id != {$idInt} " : "")." ");
		if($this->capture_err())
			return $this->capture_err();
		$check = ($check_qry && $check_qry instanceof mysqli_result) ? $check_qry->num_rows : 0;
		if($check > 0){
			$resp['status'] = 'failed';
			$resp['msg'] = " File Name already exist.";
			return json_encode($resp);
			exit;
		}
		if(empty($id)){
			$sql = "INSERT INTO `generated_id` set {$data}, `image_path` = '' ";
		}else{
			$sql = "UPDATE `generated_id` set {$data} where id = '{$idInt}' ";
		}
		$save = $this->conn->query($sql);
		if($save){
			$gid = empty($id) ? $this->conn->insert_id : $idInt ;
			$img_src = 'uploads/generated/'.$name.'.png';
			$old_file = "";
			if($idInt > 0){
				$old_qry = @$this->conn->query("SELECT image_path FROM `generated_id` where id = '{$gid}' ");
				if ($old_qry && $old_qry instanceof mysqli_result && $old_qry->num_rows > 0) {
					$old_row = $old_qry->fetch_array();
					$old_file = isset($old_row['image_path']) ? $old_row['image_path'] : '';
				}
			}
			if($this->capture_err()) return $this->capture_err();
			
			$parts = explode(',', isset($id_ss) ? $id_ss : '');
			$image_data_val = '';
			if (isset($parts[1])) {
				$decoded = base64_decode(str_replace(' ','+',$parts[1]));
				$img = @imagecreatefromstring($decoded);
				if ($img !== false) {
					if(!empty($old_file) && $old_file !== $img_src && is_file(base_app.$old_file)){
						@unlink(base_app.$old_file);
					}
					if (!is_dir(base_app.'uploads/generated')) {
						@mkdir(base_app.'uploads/generated', 0775, true);
					}
					imagepng($img,base_app.$img_src);
					if (is_file(base_app.$img_src)) {
						$image_data_val = 'data:image/png;base64,' . base64_encode(file_get_contents(base_app.$img_src));
					}
				}
			}
			$img_src_esc = $this->conn->real_escape_string($img_src);
			$img_data_esc = $this->conn->real_escape_string($image_data_val);
			$this->conn->query("UPDATE `generated_id` set image_path = '{$img_src_esc}'".($image_data_val !== '' ? ", image_data = '{$img_data_esc}'" : "")." where id = '{$gid}' ");
			if($this->capture_err()) return $this->capture_err();
			
			$resp['status'] = 'success';
			$resp['generated_url'] = validate_image($img_src);
			if(empty($id))
			$this->settings->set_flashdata('success',' Generated ID Successfully saved.');
			else
			$this->settings->set_flashdata('success',' Generated ID Successfully updated.');
			$resp['status'] = 'success';
		}else{
			$resp['status'] = 'failed';
			$resp['err'] = $this->conn->error."[{$sql}]";
		}
		return json_encode($resp);
	}
	function delete_id(){
		if (!$this->conn || !($this->conn instanceof mysqli)) {
			return json_encode(array('status' => 'failed', 'error' => 'Database connection unavailable'));
		}
		extract($_POST);
		$idEsc = $this->conn->real_escape_string(isset($id) ? $id : '');
		$qry = @$this->conn->query("SELECT image_path FROM `generated_id` where id = '{$idEsc}' ");
		$img_path = ($qry && $qry instanceof mysqli_result && $qry->num_rows > 0) ? ($qry->fetch_array()['image_path'] ?? '') : '';
		$del = $this->conn->query("DELETE FROM `generated_id` where id = '{$idEsc}'");
		if($del){
			$resp['status'] = 'success';
			$this->settings->set_flashdata('success',"Generated successfully deleted.");
			if(!empty($img_path) && is_file(base_app.$img_path)){
				unlink(base_app.$img_path);
			}
		}else{
			$resp['status'] = 'failed';
			$resp['error'] = $this->conn->error;
		}
		return json_encode($resp);

	}
	function save_leave_type(){
		extract($_POST);
		$data = "";
		foreach($_POST as $k =>$v){
			if(!in_array($k,array('id'))){
				$v = addslashes($v);
				if(!empty($data)) $data .=",";
				$data .= " `{$k}`='{$v}' ";
			}
		}
		$check = $this->conn->query("SELECT * FROM `leave_types` where `name` = '{$name}' ".(!empty($id) ? " and id != {$id} " : "")." ")->num_rows;
		if($this->capture_err())
			return $this->capture_err();
		if($check > 0){
			$resp['status'] = 'failed';
			$resp['msg'] = " Leave Type already exist.";
			return json_encode($resp);
			exit;
		}
		if(empty($id)){
			$sql = "INSERT INTO `leave_types` set {$data} ";
			$save = $this->conn->query($sql);
		}else{
			$sql = "UPDATE `leave_types` set {$data} where id = '{$id}' ";
			$save = $this->conn->query($sql);
		}
		if($save){
			$resp['status'] = 'success';
			if(empty($id))
				$this->settings->set_flashdata('success',"New Leave Type successfully saved.");
			else
				$this->settings->set_flashdata('success',"Leave Type successfully updated.");
		}else{
			$resp['status'] = 'failed';
			$resp['err'] = $this->conn->error."[{$sql}]";
		}
		return json_encode($resp);
	}
	function delete_leave_type(){
		extract($_POST);
		$del = $this->conn->query("DELETE FROM `leave_types` where id = '{$id}'");
		if($del){
			$resp['status'] = 'success';
			$this->settings->set_flashdata('success',"Leave Type successfully deleted.");
		}else{
			$resp['status'] = 'failed';
			$resp['error'] = $this->conn->error;
		}
		return json_encode($resp);

	}
	function generate_string($input, $strength = 10) {
		
		$input_length = strlen($input);
		$random_string = '';
		for($i = 0; $i < $strength; $i++) {
			$random_character = $input[mt_rand(0, $input_length - 1)];
			$random_string .= $random_character;
		}
	 
		return $random_string;
	}
	function upload_files(){
		extract($_POST);
		$data = "";
		if(empty($upload_code)){
			while(true){
				$code = $this->generate_string($this->permitted_chars);
				$chk = $this->conn->query("SELECT * FROM `uploads` where dir_code ='{$code}' ")->num_rows;
				if($chk <= 0){
					$upload_code = $code;
					$resp['upload_code'] =$upload_code;
					break;
				}
			}
		}

		if(!is_dir(base_app.'uploads/blog_uploads/'.$upload_code))
			mkdir(base_app.'uploads/blog_uploads/'.$upload_code);
		$dir = 'uploads/blog_uploads/'.$upload_code.'/';
		$images = array();
		for($i = 0;$i < count($_FILES['img']['tmp_name']); $i++){
			if(!empty($_FILES['img']['tmp_name'][$i])){
				$fname = $dir.(time()).'_'.$_FILES['img']['name'][$i];
				$f = 0;
				while(true){
					$f++;
					if(is_file(base_app.$fname)){
						$fname = $f."_".$fname;
					}else{
						break;
					}
				}
				$move = move_uploaded_file($_FILES['img']['tmp_name'][$i],base_app.$fname);
				if($move){
					$this->conn->query("INSERT INTO `uploads` (dir_code,user_id,file_path)VALUES('{$upload_code}','{$this->settings->userdata('id')}','{$fname}')");
					$this->capture_err();
					$images[] = $fname;
				}
			}
		}
		$resp['images'] = $images;
		$resp['status'] = 'success';
		return json_encode($resp);
	}
	function save_employee(){
		foreach($_POST as $k =>$v){
			$_POST[$k] = addslashes($v);
		}
		extract($_POST);
		$chk = $this->conn->query("SELECT * FROM `employee_meta` where meta_field ='employee_id' and  meta_value = '{$employee_id}' ".($id>0? " and user_id!= '{$id}' " : ""))->num_rows;
		$this->capture_err();
		if($chk > 0){
			$resp['status'] = 'failed';
			$resp['msg'] = "Employee ID already exist in the database. Please review and try again.";
			return json_encode($resp);
			exit;
		}
		$chk2 = $this->conn->query("SELECT * FROM `users` where username ='{$username}' ".($id>0? " and id!= '{$id}' " : ""))->num_rows;
		$this->capture_err();
		if($chk2 > 0){
			$resp['status'] = 'failed';
			$resp['msg'] = "Username is not available. Please review and try again.";
			return json_encode($resp);
			exit;
		}
		$data = "";
		foreach($_POST as $k =>$v){
			if(in_array($k,array('firstname','lastname','middlename','username','type'))){
				if(!empty($data)) $data.=" , ";
				$data .= " `{$k}` = '{$v}' ";
			}
		}
		if(empty($id))
		$data .= ", `password` = md5('{$employee_id}') ";
		if(empty($id))
			$sql1 = "INSERT INTO `users` set {$data} ";
		else
			$sql1 = "UPDATE `users` set {$data}' where id = '{$id}' ";
		
		$save1 = $this->conn->query($sql1);
		$this->capture_err();
		if(!$save1){
			$resp['status'] = 'failed';
			$resp['error_sql'] = $sql1;
		}
		$user_id = empty($id) ? $this->conn->insert_id : $id ;
		$this->conn->query("DELETE FROM `employee_meta` where user_id = '{$user_id}' and meta_field not in ('leave_type_ids','leave_type_credits') ");
		$this->capture_err();
		$data = "";
		foreach($_POST as $k =>$v){
			if(!in_array($k,array('id','avatar'))){
				if(!empty($data)) $data .=",";
				$v = addslashes($v);
				$data .= " ('{$user_id}','{$k}','{$v}') ";
			}
		}
		if(!isset($approver)){
			$data .= ", ('{$user_id}','approver','off') ";
		}
		
		$sql = "INSERT INTO `employee_meta` (`user_id`,`meta_field`,`meta_value`) VALUES {$data} ";
		$save = $this->conn->query($sql);
		$this->capture_err();
		if($save){
			$resp['status'] = 'success';
			$resp['id'] = $user_id;
			if(empty($id))
				$this->settings->set_flashdata('success',"New Driver successfully saved.");
			else
				$this->settings->set_flashdata('success',"Driver Details successfully updated.");
			$dir = 'uploads/';
			if(!is_dir(base_app.$dir))
				mkdir(base_app.$dir);
			if(isset($_FILES['img'])){
				if(!empty($_FILES['img']['tmp_name']) && isset($_SESSION['userdata']) && isset($_SESSION['system_info'])){
					$fname = $dir.$user_id."_user.".(pathinfo($_FILES['img']['name'], PATHINFO_EXTENSION));
					$move =  move_uploaded_file($_FILES['img']['tmp_name'],base_app.$fname);
					if($move){
						$this->conn->query("UPDATE `users` set `avatar` = '{$fname}' where id ='{$user_id}' ");
						if(!empty($avatar) && is_file(base_app.$avatar))
							unlink(base_app.$avatar);
					}
				}
			}
		}else{
			$resp['status'] = 'failed';
			$resp['err'] = $this->conn->error."[{$sql}]";
		}
		return json_encode($resp);
	}
	function reset_password(){
		extract($_POST);
		$employee_id = $this->conn->query("SELECT meta_value FROM `employee_meta` where meta_field = 'employee_id' and user_id = '{$id}'")->fetch_array()['meta_value'];
		$this->capture_err();
		$update = $this->conn->query("UPDATE `users` set `password` = md5('{$employee_id}') where id = '{$id}'");
		$this->capture_err();
		$resp['status']='success';
		$this->settings->set_flashdata('success',' User\'s password successfully updated. ');
		return json_encode($resp);
	}
	function delete_img(){
		extract($_POST);
		if(is_file(base_app.$path)){
			if(unlink(base_app.$path)){
				$del = $this->conn->query("DELETE FROM `uploads` where file_path = '{$path}'");
				$resp['status'] = 'success';
			}else{
				$resp['status'] = 'failed';
				$resp['error'] = 'failed to delete '.$path;
			}
		}else{
			$resp['status'] = 'failed';
			$resp['error'] = 'Unkown '.$path.' path';
		}
		return json_encode($resp);
	}
	function save_emp_leave_type(){
		extract($_POST);
		
		$leave_type_ids = array();
		$leave_type_credits = array();

		if(isset($leave_type_id) && count($leave_type_id) > 0){
			$leave_type_ids = $leave_type_id;
			foreach($leave_type_id as $k=> $v){
				$leave_type_credits[$v] = $leave_credit[$k];
			}
		}

		$this->conn->query("DELETE FROM `employee_meta` where (meta_field = 'leave_type_ids' or meta_field = 'leave_type_credits') and user_id = '{$user_id}' ");

		$leave_type_ids = implode(',',$leave_type_ids);
		$leave_type_credits = json_encode($leave_type_credits);
		$data = "('{$user_id}','leave_type_ids','{$leave_type_ids}')";
		$data .= ",('{$user_id}','leave_type_credits','{$leave_type_credits}')";
		$save = $this->conn->query("INSERT INTO `employee_meta` (`user_id`,`meta_field`,`meta_value`) Values {$data}");
		$this->capture_err();
		$resp['status'] = 'success';
		$this->settings->set_flashdata("success"," Leave Type Credits successfully updated.");
		return json_encode($resp);
	}
	function save_application(){
		extract($_POST);
		$data = "";
		foreach($_POST as $k =>$v){
			if(!in_array($k,array('id'))){
				$v = addslashes($v);
				if(!empty($data)) $data .=",";
				$data .= " `{$k}`='{$v}' ";
			}
		}
		$meta_qry = $this->conn->query("SELECT * FROM employee_meta where user_id = '{$user_id}' ");
		while($row = $meta_qry->fetch_assoc()){
			$meta[$row['meta_field']] = $row['meta_value'];
		}
		$leave_type_credits = isset($meta['leave_type_credits']) ? json_decode($meta['leave_type_credits']) : array();
		$ltc = array();
		foreach($leave_type_credits as $k=> $v){
			$ltc[$k] = $v;
		}
		$used = $this->conn->query("SELECT COALESCE(sum(`leave_days`),0) as total FROM leave_applications where user_id = '{$user_id}' and `leave_type_id` = '{$leave_type_id}' and date_format(date_start,'%Y') = '".date('Y')."' and date_format(date_end,'%Y') = '".date('Y')."' and status = 1 ")->fetch_array()['total'];
		$allowed = (isset($ltc[$leave_type_id])) ? $ltc[$leave_type_id] : 0;
		$available =  $allowed - $used;
		if(!isset($ltc[$leave_type_id])){
			$resp['status'] = 'failed';
			$resp['msg'] = " Selected employee does not have previlege for the selected leave type.";
			return json_encode($resp);
			exit;
		}
		if($leave_days > $available){
			$resp['status'] = 'failed';
			$resp['msg'] = " Days of Leave is greated than available days of selected leave type. Available ({$available}).";
			return json_encode($resp);
			exit;
		}
		$check = $this->conn->query("SELECT * FROM `leave_applications` where (('{$date_start}' BETWEEN date(date_start) and date(date_end)) OR ('{$date_end}' BETWEEN date(date_start) and date(date_end))) and user_id = '{$user_id}' and status in (0,1) ".(!empty($id) ? " and id != {$id} " : "")." ")->num_rows;
		if($this->capture_err())
			return $this->capture_err();
		if($check > 0){
			$resp['status'] = 'failed';
			$resp['msg'] = " Leave date has conflict to other applications. Please review and try again.";
			return json_encode($resp);
			exit;
		}
		if(empty($id)){
			$sql = "INSERT INTO `leave_applications` set {$data} ";
			$save = $this->conn->query($sql);
		}else{
			$sql = "UPDATE `leave_applications` set {$data} where id = '{$id}' ";
			$save = $this->conn->query($sql);
		}
		if($save){
			$resp['status'] = 'success';
			if(empty($id))
				$this->settings->set_flashdata('success',"New Leave Application successfully saved.");
			else
				$this->settings->set_flashdata('success',"Leave Application successfully updated.");
		}else{
			$resp['status'] = 'failed';
			$resp['err'] = $this->conn->error."[{$sql}]";
		}
		return json_encode($resp);
	}
	function delete_application(){
		extract($_POST);
		$del = $this->conn->query("DELETE FROM `leave_applications` where id = '{$id}'");
		if($del){
			$resp['status'] = 'success';
			$this->settings->set_flashdata('success',"Leave Application successfully deleted.");
		}else{
			$resp['status'] = 'failed';
			$resp['error'] = $this->conn->error;
		}
		return json_encode($resp);

	}
	function update_status(){
		extract($_POST);
		$data = "";
		foreach($_POST as $k =>$v){
			if(!in_array($k,array('id'))){
				$v = addslashes($v);
				if(!empty($data)) $data .=",";
				$data .= " `{$k}`='{$v}' ";
			}
		}
		$sql = "UPDATE `leave_applications` set {$data} where id = '{$id}' ";
		$save = $this->conn->query($sql);
		$this->capture_err();
		$resp['status'] = 'success';
		return json_encode($resp);
	}
}

$Master = new Master();
$action = !isset($_GET['f']) ? 'none' : strtolower($_GET['f']);
$sysset = new SystemSettings();
switch ($action) {
	case 'save_template':
		echo $Master->save_template();
	break;
	case 'delete_template':
		echo $Master->delete_template();
	break;
	case 'save_generate':
		echo $Master->save_generate();
	break;
	case 'delete_id':
		echo $Master->delete_id();
	break;
	case 'save_leave_type':
		echo $Master->save_leave_type();
	break;
	case 'delete_leave_type':
		echo $Master->delete_leave_type();
	break;
	case 'upload_files':
		echo $Master->upload_files();
	break;
	case 'save_employee':
		echo $Master->save_employee();
	break;
	case 'reset_password':
		echo $Master->reset_password();
	break;
	case 'save_emp_leave_type':
		echo $Master->save_emp_leave_type();
	break;
	case 'save_application':
		echo $Master->save_application();
	break;
	case 'delete_application':
		echo $Master->delete_application();
	break;
	case 'update_status':
		echo $Master->update_status();
	break;
	case 'delete_img':
		echo $Master->delete_img();
	break;
	default:
		// echo $sysset->index();
		break;
}