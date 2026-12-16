<?php
// Nhân viên duyệt yêu cầu đăng ký thuê phòng do khách gửi từ cổng khách hàng (khachhang/).
require __DIR__ . '/inc/bootstrap.php';
require_login();

if (is_post() && in_array(post('do'), ['approve', 'reject'], true)) {
    $id = (int)post('id'); $approve = post('do') === 'approve';
    run(function () use ($id, $approve) {
        $r = row("SELECT rr.*, r.room_code, r.property_id, r.status AS room_status FROM rental_requests rr JOIN rooms r ON r.id = rr.room_id WHERE rr.id = ? AND rr.status = 'PENDING'", [$id]);
        if (!$r) throw new Exception('Yêu cầu không còn ở trạng thái chờ duyệt.');
        if (!can_property($r['property_id'])) throw new Exception('Bạn không có quyền với cơ sở này.');
        if ($approve && $r['room_status'] !== 'AVAILABLE') throw new Exception('Phòng ' . $r['room_code'] . ' hiện không còn trống.');
        $note = nul(post('response_note'));
        q('UPDATE rental_requests SET status = ?, response_note = ?, handled_by = ?, handled_at = NOW() WHERE id = ?',
          [$approve ? 'APPROVED' : 'REJECTED', $note, user()['id'], $id]);
        $body = $approve
            ? 'Yêu cầu thuê phòng ' . $r['room_code'] . ' của bạn đã được duyệt. Chủ trọ sẽ liên hệ để ký hợp đồng.' . ($note ? ' Ghi chú: ' . $note : '')
            : 'Rất tiếc, yêu cầu thuê phòng ' . $r['room_code'] . ' của bạn chưa được chấp nhận.' . ($note ? ' Lý do: ' . $note : '');
        queue_notification((int)$r['tenant_id'], 'GENERAL', $approve ? 'Yêu cầu thuê phòng được duyệt' : 'Yêu cầu thuê phòng bị từ chối', $body);
    }, $approve ? 'Đã duyệt yêu cầu. Hãy tạo hợp đồng ở mục Hợp đồng.' : 'Đã từ chối yêu cầu.', 'rental_requests.php');
}

$fs = g('status', 'PENDING');
$cond = [scope_in('r.property_id')]; $par = [];
if ($fs !== 'all' && $fs !== '') { $cond[] = 'rr.status = ?'; $par[] = $fs; }
$where = 'WHERE ' . implode(' AND ', $cond);
$list = rows("SELECT rr.*, r.room_code, r.status AS room_status, r.base_rent, p.name AS pname, t.full_name, t.phone, t.email
    FROM rental_requests rr JOIN rooms r ON r.id = rr.room_id JOIN properties p ON p.id = r.property_id JOIN tenants t ON t.id = rr.tenant_id $where ORDER BY rr.id DESC LIMIT 300", $par);
$st = ['PENDING' => 'Chờ duyệt', 'APPROVED' => 'Đã duyệt', 'REJECTED' => 'Từ chối', 'CANCELLED' => 'Đã hủy'];

render_header('Yêu cầu thuê phòng');
?>
<form class="row g-2 mb-3 no-print" method="get"><div class="col-md-3"><?= select('status', ['all' => 'Mọi trạng thái'] + $st, $fs) ?></div><div class="col-auto"><button class="btn btn-outline-primary">Lọc</button></div></form>
<div class="card"><div class="table-responsive"><table class="table table-hover mb-0 align-middle">
<thead class="table-light"><tr><th>Gửi lúc</th><th>Khách</th><th>Phòng</th><th>Vào ở</th><th>Số người</th><th>Lời nhắn</th><th>Trạng thái</th><th style="min-width:260px"></th></tr></thead><tbody>
<?php foreach ($list as $r): $cl = ['PENDING' => 'warning', 'APPROVED' => 'success', 'REJECTED' => 'danger', 'CANCELLED' => 'secondary'][$r['status']]; ?><tr>
  <td class="text-nowrap"><?= dt($r['created_at']) ?></td>
  <td><?= e($r['full_name']) ?><div class="small text-muted"><?= e($r['phone']) ?> <?= e($r['email']) ?></div></td>
  <td><strong><?= e($r['room_code']) ?></strong> <?= badge('room', $r['room_status']) ?><div class="small text-muted"><?= e($r['pname']) ?> · <?= vnd($r['base_rent']) ?></div></td>
  <td><?= d($r['desired_start_date']) ?></td><td><?= (int)$r['occupants'] ?></td><td class="small" style="max-width:220px"><?= e($r['message']) ?></td>
  <td><span class="badge text-bg-<?= $cl ?>"><?= e($st[$r['status']]) ?></span><?php if ($r['response_note']): ?><div class="small text-muted"><?= e($r['response_note']) ?></div><?php endif; ?></td>
  <td><?php if ($r['status'] === 'PENDING'): ?>
    <form method="post" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <input name="response_note" class="form-control form-control-sm" placeholder="Ghi chú gửi khách">
      <button name="do" value="approve" class="btn btn-sm btn-success">Duyệt</button><button name="do" value="reject" class="btn btn-sm btn-outline-danger">Từ chối</button></form><?php endif; ?></td>
</tr><?php endforeach; if (!$list) echo '<tr><td colspan="8" class="text-center text-muted py-4">Không có yêu cầu nào.</td></tr>'; ?>
</tbody></table></div></div>
<?php render_footer();
