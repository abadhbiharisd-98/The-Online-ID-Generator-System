<?php
$generatedCount = 0;
$templateCount  = 0;
$usersCount     = 0;
$recentIds      = array();
$templatesList  = array();
$dbConnected    = (isset($conn) && $conn instanceof mysqli && !$conn->connect_errno);
$activeDbName   = (isset($db) && !empty($db->activeDatabase)) ? $db->activeDatabase : (defined('DB_NAME') ? DB_NAME : 'id_generator_db');

if ($dbConnected) {
    $q1 = @$conn->query("SELECT COUNT(*) AS cnt FROM `generated_id`");
    if ($q1 && $q1 instanceof mysqli_result && ($r = $q1->fetch_assoc())) {
        $generatedCount = (int)$r['cnt'];
    }
    $q2 = @$conn->query("SELECT COUNT(*) AS cnt FROM `id_format`");
    if ($q2 && $q2 instanceof mysqli_result && ($r = $q2->fetch_assoc())) {
        $templateCount = (int)$r['cnt'];
    }
    $q3 = @$conn->query("SELECT COUNT(*) AS cnt FROM `users`");
    if ($q3 && $q3 instanceof mysqli_result && ($r = $q3->fetch_assoc())) {
        $usersCount = (int)$r['cnt'];
    }

    $qRecent = @$conn->query("SELECT * FROM `generated_id` ORDER BY `date_created` DESC, `id` DESC LIMIT 6");
    if ($qRecent && $qRecent instanceof mysqli_result) {
        while ($row = $qRecent->fetch_assoc()) {
            $recentIds[] = $row;
        }
    }

    $qTpl = @$conn->query("SELECT * FROM `id_format` ORDER BY `name` ASC LIMIT 6");
    if ($qTpl && $qTpl instanceof mysqli_result) {
        while ($row = $qTpl->fetch_assoc()) {
            $templatesList[] = $row;
        }
    }
}

function dash_resolve_img($relPath, $imageData = '') {
    $relPath = trim((string)$relPath);
    if ($relPath !== '' && is_file(base_app . $relPath)) {
        return base_url . $relPath . '?v=' . filemtime(base_app . $relPath);
    }
    if (!empty($imageData) && strpos($imageData, 'data:image/') === 0) {
        $parts = explode(',', $imageData, 2);
        if (isset($parts[1]) && ($bin = base64_decode($parts[1])) !== false && $relPath !== '') {
            $dir = dirname(base_app . $relPath);
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            if (@file_put_contents(base_app . $relPath, $bin) !== false && is_file(base_app . $relPath)) {
                return base_url . $relPath . '?v=' . filemtime(base_app . $relPath);
            }
        }
        return $imageData;
    }
    return validate_image($relPath);
}
?>

<style>
  .dash-thumb {
    width: 48px;
    height: 48px;
    object-fit: contain;
    background: #f4f6f9;
    border: 1px solid #dee2e6;
    border-radius: 6px;
    padding: 2px;
  }
  .small-box .icon > i {
    font-size: 56px;
    top: 16px;
  }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <div>
    <h2 class="mb-0">Welcome to <?php echo htmlspecialchars($_settings->info('name') ?: 'Online ID Generator System - PHP'); ?></h2>
    <small class="text-muted">Overview &amp; quick shortcuts for templates and generated ID cards</small>
  </div>
  <div class="mt-2 mt-md-0">
    <a href="<?php echo base_url ?>admin/index.php?page=generate" class="btn btn-primary btn-sm mr-1">
      <i class="fas fa-plus-circle mr-1"></i> Generate ID
    </a>
    <a href="<?php echo base_url ?>admin/index.php?page=templates/manage_template" class="btn btn-info btn-sm">
      <i class="fas fa-id-card mr-1"></i> New Template
    </a>
  </div>
</div>
<hr>

<!-- Summary KPI Boxes -->
<div class="row">
  <div class="col-lg-3 col-6">
    <div class="small-box bg-info">
      <div class="inner">
        <h3><?php echo $generatedCount; ?></h3>
        <p>Generated IDs</p>
      </div>
      <div class="icon">
        <i class="fas fa-id-badge"></i>
      </div>
      <a href="<?php echo base_url ?>admin/index.php?page=generate/list" class="small-box-footer">
        View List <i class="fas fa-arrow-circle-right"></i>
      </a>
    </div>
  </div>

  <div class="col-lg-3 col-6">
    <div class="small-box bg-success">
      <div class="inner">
        <h3><?php echo $templateCount; ?></h3>
        <p>ID Templates</p>
      </div>
      <div class="icon">
        <i class="fas fa-id-card"></i>
      </div>
      <a href="<?php echo base_url ?>admin/index.php?page=templates" class="small-box-footer">
        Manage Templates <i class="fas fa-arrow-circle-right"></i>
      </a>
    </div>
  </div>

  <div class="col-lg-3 col-6">
    <div class="small-box bg-warning">
      <div class="inner">
        <h3><?php echo $usersCount; ?></h3>
        <p>System Users</p>
      </div>
      <div class="icon">
        <i class="fas fa-users"></i>
      </div>
      <a href="<?php echo base_url ?>admin/index.php?page=user" class="small-box-footer">
        My Account <i class="fas fa-arrow-circle-right"></i>
      </a>
    </div>
  </div>

  <div class="col-lg-3 col-6">
    <div class="small-box <?php echo $dbConnected ? 'bg-primary' : 'bg-danger'; ?>">
      <div class="inner">
        <h3 style="font-size: 1.5rem; line-height: 2.2rem;"><?php echo $dbConnected ? 'Connected' : 'Offline'; ?></h3>
        <p>DB: <?php echo htmlspecialchars($activeDbName); ?></p>
      </div>
      <div class="icon">
        <i class="fas fa-database"></i>
      </div>
      <a href="<?php echo base_url ?>db_setup.php" target="_blank" class="small-box-footer">
        DB Health &amp; Setup <i class="fas fa-arrow-circle-right"></i>
      </a>
    </div>
  </div>
</div>

<!-- Recent Generated IDs & Available Templates -->
<div class="row">
  <div class="col-lg-6 mb-3">
    <div class="card card-outline card-primary h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0"><i class="fas fa-th-list mr-1"></i> Recent Generated IDs</h3>
        <a href="<?php echo base_url ?>admin/index.php?page=generate/list" class="btn btn-xs btn-outline-primary ml-auto">View All</a>
      </div>
      <div class="card-body p-0">
        <?php if (empty($recentIds)): ?>
          <div class="p-4 text-center text-muted">
            No generated IDs yet. <a href="<?php echo base_url ?>admin/index.php?page=generate">Generate one now</a>.
          </div>
        <?php else: ?>
          <ul class="list-group list-group-flush">
            <?php foreach ($recentIds as $item):
              $thumb = dash_resolve_img($item['image_path'] ?? '', $item['image_data'] ?? '');
            ?>
              <li class="list-group-item d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center" style="min-width:0;">
                  <img src="<?php echo htmlspecialchars($thumb); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" class="dash-thumb mr-3">
                  <div style="min-width:0;">
                    <a href="<?php echo base_url ?>admin/index.php?page=generate/index&id=<?php echo (int)$item['id']; ?>" class="font-weight-bold text-dark d-block text-truncate">
                      <?php echo htmlspecialchars($item['name']); ?>
                    </a>
                    <?php if (!empty($item['date_created'])): ?>
                      <small class="text-muted"><i class="far fa-clock mr-1"></i><?php echo date('M d, Y h:i A', strtotime($item['date_created'])); ?></small>
                    <?php endif; ?>
                  </div>
                </div>
                <div class="ml-2 flex-shrink-0">
                  <a href="<?php echo base_url ?>admin/index.php?page=generate/index&id=<?php echo (int)$item['id']; ?>" class="btn btn-xs btn-info mr-1" title="Edit">
                    <i class="fas fa-edit"></i>
                  </a>
                  <a href="<?php echo htmlspecialchars($thumb); ?>" download="<?php echo htmlspecialchars($item['name']); ?>.png" class="btn btn-xs btn-primary" title="Download">
                    <i class="fas fa-download"></i>
                  </a>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-6 mb-3">
    <div class="card card-outline card-success h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0"><i class="fas fa-id-card mr-1"></i> Available ID Templates</h3>
        <a href="<?php echo base_url ?>admin/index.php?page=templates" class="btn btn-xs btn-outline-success ml-auto">Manage All</a>
      </div>
      <div class="card-body p-0">
        <?php if (empty($templatesList)): ?>
          <div class="p-4 text-center text-muted">
            No templates found. <a href="<?php echo base_url ?>admin/index.php?page=templates/manage_template">Create a template</a>.
          </div>
        <?php else: ?>
          <ul class="list-group list-group-flush">
            <?php foreach ($templatesList as $tpl):
              $tplThumb = dash_resolve_img('uploads/templates/template_' . (int)$tpl['id'] . '.png', $tpl['image_data'] ?? '');
            ?>
              <li class="list-group-item d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center" style="min-width:0;">
                  <img src="<?php echo htmlspecialchars($tplThumb); ?>" alt="<?php echo htmlspecialchars($tpl['name']); ?>" class="dash-thumb mr-3">
                  <div style="min-width:0;">
                    <a href="<?php echo base_url ?>admin/index.php?page=templates/manage_template&id=<?php echo (int)$tpl['id']; ?>" class="font-weight-bold text-dark d-block text-truncate">
                      <?php echo htmlspecialchars($tpl['name']); ?>
                    </a>
                    <small class="text-muted">Size: <?php echo htmlspecialchars($tpl['width']); ?>&Prime; &times; <?php echo htmlspecialchars($tpl['height']); ?>&Prime;</small>
                  </div>
                </div>
                <div class="ml-2 flex-shrink-0">
                  <a href="<?php echo base_url ?>admin/index.php?page=templates/manage_template&id=<?php echo (int)$tpl['id']; ?>" class="btn btn-xs btn-info mr-1" title="Edit Template">
                    <i class="fas fa-edit"></i>
                  </a>
                  <a href="<?php echo base_url ?>admin/index.php?page=generate&template=<?php echo (int)$tpl['id']; ?>" class="btn btn-xs btn-success">
                    <i class="fas fa-magic mr-1"></i> Use Template
                  </a>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
