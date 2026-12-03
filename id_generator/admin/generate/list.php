<?php if($_settings->chk_flashdata('success')): ?>
<script>
	alert_toast("<?php echo $_settings->flashdata('success') ?>",'success')
</script>
<?php endif;?>

<?php
/**
 * Resolve generated ID preview URL, auto-restoring ephemeral disk files from Aiven DB image_data if needed.
 */
function resolve_generated_id_image($row) {
	$relPath = isset($row['image_path']) ? trim($row['image_path']) : '';
	if ($relPath !== '' && is_file(base_app . $relPath)) {
		return base_url . $relPath . '?v=' . filemtime(base_app . $relPath);
	}
	if (!empty($row['image_data']) && strpos($row['image_data'], 'data:image/') === 0) {
		$parts = explode(',', $row['image_data'], 2);
		if (isset($parts[1])) {
			$bin = base64_decode($parts[1]);
			if ($bin !== false) {
				if ($relPath === '') {
					$safeName = preg_replace('/[^a-zA-Z0-9_-]/', '', $row['name'] ?? ('id_' . ($row['id'] ?? '0')));
					$relPath = 'uploads/generated/' . $safeName . '.png';
				}
				$dir = dirname(base_app . $relPath);
				if (!is_dir($dir)) {
					@mkdir($dir, 0775, true);
				}
				if (@file_put_contents(base_app . $relPath, $bin) !== false && is_file(base_app . $relPath)) {
					return base_url . $relPath . '?v=' . filemtime(base_app . $relPath);
				}
			}
		}
		return $row['image_data'];
	}
	return validate_image($relPath);
}

$generatedIds = array();
$qry = (isset($conn) && $conn instanceof mysqli) ? @$conn->query("SELECT * FROM `generated_id` order by `date_created` desc, `name` asc") : false;
if ($qry && $qry instanceof mysqli_result) {
	while ($r = $qry->fetch_assoc()) {
		$generatedIds[] = $r;
	}
}
?>

<style>
    .img-template{
        height: 230px;
        width: 100%;
		background: #f4f6f9;
        object-fit: contain;
        object-position: center center;
        padding: 10px;
        border-bottom: 1px solid #e9ecef;
        cursor: pointer;
    }
    .id-card-box{
        transition: transform 0.15s ease, box-shadow 0.15s ease;
        border: 1px solid #dee2e6;
    }
    .id-card-box:hover{
        transform: translateY(-2px);
        box-shadow: 0 6px 18px rgba(0,0,0,0.08);
    }
    #viewer_modal .modal-content img{
        max-width: 100%;
        height: auto;
        display: block;
        margin: 0 auto;
    }
</style>
<div class="card card-outline card-primary">
	<div class="card-header d-flex flex-wrap justify-content-between align-items-center">
		<h3 class="card-title mb-0">
			List of Generated ID
			<span class="badge badge-info ml-2"><?php echo count($generatedIds); ?></span>
		</h3>
		<div class="card-tools ml-auto d-flex align-items-center">
			<div class="input-group input-group-sm mr-2" style="width: 220px;">
				<input type="text" id="search-generated-id" class="form-control" placeholder="Search ID name...">
				<div class="input-group-append">
					<span class="input-group-text"><i class="fas fa-search"></i></span>
				</div>
			</div>
			<a href="<?php echo base_url ?>admin/index.php?page=generate" class="btn btn-flat btn-sm btn-primary"><span class="fas fa-plus"></span> Create New</a>
		</div>
	</div>
	<div class="card-body">
		<div class="container-fluid">
			<?php if (empty($generatedIds)): ?>
				<div class="text-center py-5 text-muted">
					<i class="fas fa-id-card fa-3x mb-3"></i>
					<h5>No Generated IDs Found</h5>
					<p class="mb-3">Database me abhi koi generated ID save nahi hai.</p>
					<a href="<?php echo base_url ?>admin/index.php?page=generate" class="btn btn-primary btn-sm">
						<i class="fas fa-plus mr-1"></i> Generate Your First ID
					</a>
				</div>
			<?php else: ?>
				<div class="row" id="generated-id-grid">
					<?php foreach ($generatedIds as $row):
						$imgUrl = resolve_generated_id_image($row);
						$editUrl = base_url . 'admin/index.php?page=generate/index&id=' . (int)$row['id'];
						$safeFileName = preg_replace('/[^a-zA-Z0-9_-]/', '', $row['name']) . '.png';
					?>
						<div class="col-12 col-sm-6 col-md-4 mb-3 generated-id-item" data-name="<?php echo htmlspecialchars(strtolower($row['name'])); ?>">
							<div class="card h-100 id-card-box">
								<img src="<?php echo htmlspecialchars($imgUrl); ?>" alt="<?php echo htmlspecialchars($row['name']); ?>" class="card-img-top img-template view_id_preview" data-title="<?php echo htmlspecialchars($row['name']); ?>">
								<div class="card-body d-flex flex-column justify-content-between">
									<div>
										<a href="<?php echo $editUrl; ?>" class="text-dark">
											<h5 class="mb-1 text-truncate" title="<?php echo htmlspecialchars($row['name']); ?>"><?php echo htmlspecialchars($row['name']); ?></h5>
										</a>
										<?php if (!empty($row['date_created'])): ?>
											<small class="text-muted d-block mb-2"><i class="far fa-clock mr-1"></i><?php echo date('M d, Y h:i A', strtotime($row['date_created'])); ?></small>
										<?php endif; ?>
									</div>
									<div class="d-flex justify-content-end flex-wrap pt-2 border-top">
										<button class="btn btn-xs btn-secondary view_id mr-1 mb-1" type="button" data-path="<?php echo htmlspecialchars($imgUrl); ?>" data-title="<?php echo htmlspecialchars($row['name']); ?>" title="Preview"><i class="fa fa-eye"></i></button>
										<a class="btn btn-xs btn-info mr-1 mb-1" href="<?php echo $editUrl; ?>" title="Edit ID"><i class="fa fa-edit"></i></a>
										<button class="btn btn-xs btn-success print_id mr-1 mb-1" type="button" data-path="<?php echo htmlspecialchars($imgUrl); ?>" title="Print"><i class="fa fa-print"></i></button>
										<a class="btn btn-xs btn-primary download_id mr-1 mb-1" href="<?php echo htmlspecialchars($imgUrl); ?>" download="<?php echo htmlspecialchars($safeFileName); ?>" data-id="<?php echo (int)$row['id']; ?>" title="Download PNG"><i class="fa fa-download"></i></a>
										<button class="btn btn-xs btn-danger delete_id mb-1" type="button" data-id="<?php echo (int)$row['id']; ?>" title="Delete"><i class="fa fa-trash"></i></button>
									</div>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<div id="no-search-results" class="text-center py-4 text-muted d-none">
					No matching Generated ID found.
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
<script>
	$(document).ready(function(){
		$('#search-generated-id').on('input', function(){
			var q = $(this).val().toLowerCase().trim();
			var visible = 0;
			$('.generated-id-item').each(function(){
				var name = $(this).attr('data-name') || '';
				if(q === '' || name.indexOf(q) !== -1){
					$(this).removeClass('d-none');
					visible++;
				}else{
					$(this).addClass('d-none');
				}
			});
			if(visible === 0 && $('.generated-id-item').length > 0){
				$('#no-search-results').removeClass('d-none');
			}else{
				$('#no-search-results').addClass('d-none');
			}
		});

		$('.view_id, .view_id_preview').click(function(){
			var src = $(this).attr('data-path') || $(this).attr('src');
			if(src){
				viewer_modal(src);
			}
		});

		$('.delete_id').click(function(){
			_conf("Are you sure to delete this Generated ID permanently?","delete_id",[$(this).attr('data-id')])
		});

        $('.print_id').click(function(){
            var path = $(this).attr('data-path');
            var nw = window.open("","_blank","width=900,height=700");
            if(nw){
                nw.document.write('<!DOCTYPE html><html><head><title>Print ID</title><style>body{margin:0;display:flex;justify-content:center;align-items:center;min-height:100vh;}img{max-width:100%;height:auto;}</style></head><body><img id="print-img" src="' + path + '" /></body></html>');
                nw.document.close();
                var imgEl = nw.document.getElementById('print-img');
                var printed = false;
                var triggerPrint = function(){
                    if(printed) return;
                    printed = true;
                    nw.focus();
                    nw.print();
                    setTimeout(function(){ nw.close(); }, 300);
                };
                if(imgEl && imgEl.complete){
                    setTimeout(triggerPrint, 150);
                }else if(imgEl){
                    imgEl.onload = function(){ setTimeout(triggerPrint, 100); };
                    setTimeout(triggerPrint, 2000);
                }else{
                    setTimeout(triggerPrint, 300);
                }
            }else{
                alert_toast("Please allow popups to print ID.", "warning");
            }
        });
	});

	function delete_id($id){
		start_loader();
		$.ajax({
			url:_base_url_+"classes/Master.php?f=delete_id",
			method:"POST",
			data:{id: $id},
			dataType:"json",
			error:err=>{
				console.log(err)
				alert_toast("An error occured.",'error');
				end_loader();
			},
			success:function(resp){
				if(typeof resp== 'object' && resp.status == 'success'){
					location.reload();
				}else{
					alert_toast("An error occured.",'error');
					end_loader();
				}
			}
		})
	}
</script>
