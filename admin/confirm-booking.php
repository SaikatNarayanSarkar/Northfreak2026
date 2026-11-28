<?php
require_once __DIR__ . '/../includes/auth.php';

// ============================================================
// POST — quick cancel / revert
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['cancel','revert'], true)) {
    if (!csrf_check($_POST['csrf'] ?? '')) { http_response_code(403); die('Invalid form token.'); }
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'];
    $new    = $action === 'cancel' ? 'cancelled' : 'pending';
    if ($new === 'pending') {
        // Free up rooms when reverting
        $pdo->prepare("DELETE FROM booking_rooms WHERE enquiry_id=?")->execute([$id]);
    }
    $pdo->prepare("UPDATE enquiries SET status=? WHERE id=?")->execute([$new, $id]);
    redirect(SITE_URL . '/admin/enquiries.php');
}

// ============================================================
// POST — full confirm with multi-room allocation
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm') {
    if (!csrf_check($_POST['csrf'] ?? '')) { http_response_code(403); die('Invalid form token.'); }

    $id        = (int)($_POST['id'] ?? 0);
    $check_in  = $_POST['check_in']  ?? '';
    $check_out = $_POST['check_out'] ?? '';
    $room_ids  = $_POST['room_ids']  ?? [];
    if (!is_array($room_ids)) $room_ids = [];
    $room_ids = array_values(array_unique(array_map('intval', $room_ids)));
    $room_ids = array_filter($room_ids, fn($x) => $x > 0);

    $err = null;
    if (!$id)                                                 $err = 'Missing enquiry.';
    elseif (!$check_in || !$check_out)                        $err = 'Please set both check-in and check-out dates.';
    elseif (strtotime($check_out) <= strtotime($check_in))    $err = 'Check-out must be after check-in.';
    elseif (empty($room_ids))                                  $err = 'Please select at least one room.';
    else {
        foreach ($room_ids as $rid) {
            if (!is_room_available($pdo, (int)$rid, $check_in, $check_out, $id)) {
                $stmt = $pdo->prepare("SELECT room_number FROM rooms WHERE id=?");
                $stmt->execute([$rid]);
                $rn = $stmt->fetchColumn() ?: ('#' . $rid);
                $err = "Room $rn is no longer available for those dates.";
                break;
            }
        }
    }

    if ($err) {
        $qs = http_build_query([
            'id'        => $id,
            'check_in'  => $check_in,
            'check_out' => $check_out,
            'err'       => $err,
        ]);
        redirect(SITE_URL . '/admin/confirm-booking.php?' . $qs);
    }

    // Ensure a booking_code exists (generate on first confirm)
    $stmt = $pdo->prepare("SELECT booking_code FROM enquiries WHERE id=?");
    $stmt->execute([$id]);
    $existingCode = $stmt->fetchColumn();
    if (!$existingCode) {
        $code = generate_booking_code($pdo);
        $pdo->prepare("UPDATE enquiries SET booking_code=? WHERE id=?")->execute([$code, $id]);
    }

    // Update dates + status
    $pdo->prepare("UPDATE enquiries
                   SET status='confirmed', check_in=?, check_out=?
                   WHERE id=?")
        ->execute([$check_in, $check_out, $id]);

    // Replace room assignments atomically
    $pdo->beginTransaction();
    try {
        $pdo->prepare("DELETE FROM booking_rooms WHERE enquiry_id=?")->execute([$id]);
        $ins = $pdo->prepare("INSERT INTO booking_rooms (enquiry_id, room_id) VALUES (?, ?)");
        foreach ($room_ids as $rid) $ins->execute([$id, (int)$rid]);
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        redirect(SITE_URL . '/admin/confirm-booking.php?id=' . $id . '&err=' . urlencode('Failed to assign rooms: ' . $e->getMessage()));
    }

    redirect(SITE_URL . '/admin/enquiries.php?confirmed=1');
}

// ============================================================
// GET — render the confirmation UI
// ============================================================
$id = (int)($_GET['id'] ?? 0);
if (!$id) redirect(SITE_URL . '/admin/enquiries.php');

$stmt = $pdo->prepare("SELECT e.*, p.title AS package_title, p.slug AS package_slug
                       FROM enquiries e
                       LEFT JOIN packages p ON p.id = e.package_id
                       WHERE e.id = ?");
$stmt->execute([$id]);
$enq = $stmt->fetch();
if (!$enq) redirect(SITE_URL . '/admin/enquiries.php');

$today     = date('Y-m-d');
$tomorrow  = date('Y-m-d', strtotime('+1 day'));
$check_in  = $_GET['check_in']  ?? $enq['check_in']  ?? $today;
$check_out = $_GET['check_out'] ?? $enq['check_out'] ?? $tomorrow;
$err       = $_GET['err'] ?? null;

$rooms          = $pdo->query("SELECT * FROM rooms WHERE is_active=1 ORDER BY room_number")->fetchAll();
$assignedRoomIds = get_room_ids_for_enquiry($pdo, $id);

// Determine availability + blocker per room
$roomStatus = [];
foreach ($rooms as $r) {
    $available = is_room_available($pdo, (int)$r['id'], $check_in, $check_out, $id);
    $blocker = null;
    if (!$available) {
        $bs = $pdo->prepare("SELECT e.name, e.check_in, e.check_out, e.booking_code
                             FROM booking_rooms br
                             JOIN enquiries e ON e.id = br.enquiry_id
                             WHERE e.status='confirmed' AND br.room_id=? AND e.id<>?
                               AND e.check_in < ? AND e.check_out > ?
                             ORDER BY e.check_in LIMIT 1");
        $bs->execute([(int)$r['id'], $id, $check_out, $check_in]);
        $blocker = $bs->fetch() ?: null;
    }
    $roomStatus[$r['id']] = ['available' => $available, 'blocker' => $blocker];
}

$page_title = 'Confirm Booking';
include __DIR__ . '/../includes/admin_header.php';

$nights       = max(1, (int)round((strtotime($check_out) - strtotime($check_in)) / 86400));
$rooms_needed = max(1, (int)$enq['rooms_needed']);
?>

<div class="mb-6">
  <a href="<?= SITE_URL ?>/admin/enquiries.php" class="text-sm text-earth-500 hover:text-forest-700 inline-flex items-center gap-2">
    <i class="fa-solid fa-arrow-left text-xs"></i> Back to enquiries
  </a>
</div>

<?php if ($err): ?>
  <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">
    <i class="fa-solid fa-triangle-exclamation mr-2"></i><?= e($err) ?>
  </div>
<?php endif; ?>

<div class="grid lg:grid-cols-3 gap-8">

  <!-- LEFT: guest & booking dates & rooms -->
  <div class="lg:col-span-2 space-y-6">

    <!-- Guest info -->
    <div class="bg-mist border border-earth-100 rounded-2xl p-6">
      <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
          <div class="text-xs uppercase tracking-widest text-earth-500">Guest</div>
          <div class="font-serif text-2xl text-forest-900 mt-1"><?= e($enq['name']) ?></div>
          <div class="mt-2 flex flex-wrap gap-4 text-sm text-ink/70">
            <span><i class="fa-solid fa-envelope text-earth-500 mr-1.5"></i><?= e($enq['email']) ?></span>
            <span><i class="fa-solid fa-phone text-earth-500 mr-1.5"></i><?= e($enq['phone']) ?></span>
            <span><i class="fa-solid fa-users text-earth-500 mr-1.5"></i><?= (int)$enq['guests'] ?> guest<?= (int)$enq['guests']===1?'':'s' ?></span>
            <span><i class="fa-solid fa-door-open text-earth-500 mr-1.5"></i>Wants <?= $rooms_needed ?> room<?= $rooms_needed===1?'':'s' ?></span>
            <span><i class="fa-solid <?= plan_icon($enq['plan']) ?> text-earth-500 mr-1.5"></i><?= e(plan_label($enq['plan'])) ?></span>
          </div>
          <?php if ($enq['package_title']): ?>
            <div class="mt-3 text-sm">
              <span class="text-earth-500">Package:</span>
              <a href="<?= SITE_URL ?>/package-detail.php?slug=<?= e($enq['package_slug']) ?>" target="_blank" class="text-forest-700 hover:underline"><?= e($enq['package_title']) ?></a>
            </div>
          <?php endif; ?>
          <?php if (!empty($enq['message'])): ?>
            <div class="mt-4 p-3 rounded-lg bg-earth-100/40 text-sm italic text-ink/70">"<?= e($enq['message']) ?>"</div>
          <?php endif; ?>
        </div>
        <div class="text-right">
          <?php if (!empty($enq['booking_code'])): ?>
            <div class="text-[10px] uppercase tracking-widest text-earth-500">Booking ID</div>
            <div class="font-mono text-gold-600 text-sm mt-1"><?= e($enq['booking_code']) ?></div>
          <?php endif; ?>
          <span class="mt-2 inline-block text-xs px-2.5 py-1 rounded-full <?= $enq['status']==='confirmed'?'bg-forest-100 text-forest-700':'bg-earth-100 text-earth-700' ?> capitalize"><?= e($enq['status']) ?></span>
        </div>
      </div>
    </div>

    <!-- Dates -->
    <form method="get" action="<?= SITE_URL ?>/admin/confirm-booking.php" class="bg-mist border border-earth-100 rounded-2xl p-6">
      <div class="flex items-center justify-between mb-4">
        <h3 class="font-serif text-lg text-forest-900">Booking Dates</h3>
        <span class="text-xs text-earth-500"><?= $nights ?> night<?= $nights===1?'':'s' ?></span>
      </div>
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="grid grid-cols-2 gap-4">
        <div>
          <label class="field-label">Check-in *</label>
          <input required type="date" name="check_in" value="<?= e($check_in) ?>" class="field">
        </div>
        <div>
          <label class="field-label">Check-out *</label>
          <input required type="date" name="check_out" value="<?= e($check_out) ?>" class="field">
        </div>
      </div>
      <button type="submit" class="mt-4 inline-flex items-center gap-2 text-sm px-4 py-2 rounded-full border border-forest-900 text-forest-900 hover:bg-forest-900 hover:text-mist transition">
        <i class="fa-solid fa-arrows-rotate text-xs"></i> Re-check availability
      </button>
    </form>

    <!-- Rooms — MULTI-SELECT -->
    <form method="post" action="<?= SITE_URL ?>/admin/confirm-booking.php" class="bg-mist border border-earth-100 rounded-2xl p-6" id="confirm-form">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="id" value="<?= $id ?>">
      <input type="hidden" name="action" value="confirm">
      <input type="hidden" name="check_in" value="<?= e($check_in) ?>">
      <input type="hidden" name="check_out" value="<?= e($check_out) ?>">

      <div class="flex items-center justify-between mb-1">
        <h3 class="font-serif text-lg text-forest-900">Allocate Rooms</h3>
        <div class="text-xs text-earth-500">Guest requested <span class="font-medium text-forest-900"><?= $rooms_needed ?></span> room<?= $rooms_needed===1?'':'s' ?> · <span id="room-count">0</span> selected</div>
      </div>
      <p class="text-xs text-earth-500 mb-5">
        <span class="font-medium text-forest-900"><?= date('D, M j', strtotime($check_in)) ?></span>
        → <span class="font-medium text-forest-900"><?= date('D, M j', strtotime($check_out)) ?></span>.
        Tick any number of available rooms.
      </p>

      <?php if (empty($rooms)): ?>
        <div class="text-sm text-earth-500 text-center py-10">
          No active rooms. <a href="<?= SITE_URL ?>/admin/rooms.php" class="text-forest-700 hover:underline">Add rooms →</a>
        </div>
      <?php else: ?>
        <div class="grid sm:grid-cols-2 gap-3">
          <?php foreach ($rooms as $r):
            $s = $roomStatus[$r['id']];
            $available = $s['available'];
            $isChecked = in_array((int)$r['id'], $assignedRoomIds, true);
          ?>
            <label class="relative flex gap-3 p-4 rounded-xl border transition <?= $available ? 'border-earth-100 hover:border-forest-500 cursor-pointer bg-mist' : 'border-earth-100 opacity-60 bg-earth-100/20 cursor-not-allowed' ?>">
              <input type="checkbox" name="room_ids[]" value="<?= (int)$r['id'] ?>"
                     class="room-checkbox mt-1 accent-forest-700 shrink-0 w-4 h-4"
                     <?= $available ? '' : 'disabled' ?> <?= $isChecked ? 'checked' : '' ?>>
              <div class="flex-1">
                <div class="flex items-center justify-between">
                  <div class="font-medium text-forest-900"><?= e($r['room_number']) ?> · <?= e($r['name']) ?></div>
                  <?php if ($available): ?>
                    <span class="text-[10px] px-2 py-0.5 rounded-full bg-forest-100 text-forest-700 uppercase tracking-widest">Available</span>
                  <?php else: ?>
                    <span class="text-[10px] px-2 py-0.5 rounded-full bg-red-50 text-red-700 uppercase tracking-widest">Booked</span>
                  <?php endif; ?>
                </div>
                <div class="text-xs text-earth-500 mt-1"><i class="fa-solid fa-users text-[10px] mr-1"></i>Sleeps <?= (int)$r['capacity'] ?></div>
                <?php if (!$available && $s['blocker']): ?>
                  <div class="text-[11px] text-red-700 mt-1.5">
                    <?php if (!empty($s['blocker']['booking_code'])): ?>
                      <span class="font-mono"><?= e($s['blocker']['booking_code']) ?></span> ·
                    <?php endif; ?>
                    <?= e($s['blocker']['name']) ?> · <?= date('M j', strtotime($s['blocker']['check_in'])) ?>–<?= date('M j', strtotime($s['blocker']['check_out'])) ?>
                  </div>
                <?php endif; ?>
              </div>
            </label>
          <?php endforeach; ?>
        </div>

        <div class="mt-6 flex flex-wrap gap-3">
          <button type="submit" class="btn-primary text-sm"><i class="fa-solid fa-circle-check"></i> Confirm Booking</button>
          <a href="<?= SITE_URL ?>/admin/enquiries.php" class="px-5 py-3 rounded-full border border-earth-100 text-sm text-earth-700 hover:bg-earth-100/40">Cancel</a>
        </div>
      <?php endif; ?>
    </form>
  </div>

  <!-- RIGHT: summary -->
  <div>
    <div class="bg-forest-900 text-mist rounded-2xl p-6 sticky top-24">
      <div class="text-gold-400 text-[10px] tracking-[0.3em] uppercase">Booking Summary</div>
      <div class="font-serif text-2xl mt-2">
        <?= !empty($enq['booking_code']) ? '<span class="font-mono text-gold-400">' . e($enq['booking_code']) . '</span>' : '#' . (int)$enq['id'] ?>
      </div>
      <div class="text-sm text-mist/70 mt-1"><?= e($enq['name']) ?></div>
      <div class="mt-5 pt-5 border-t border-mist/10 space-y-3 text-sm">
        <div class="flex justify-between"><span class="text-mist/60">Check-in</span><span><?= date('M j, Y', strtotime($check_in)) ?></span></div>
        <div class="flex justify-between"><span class="text-mist/60">Check-out</span><span><?= date('M j, Y', strtotime($check_out)) ?></span></div>
        <div class="flex justify-between"><span class="text-mist/60">Nights</span><span><?= $nights ?></span></div>
        <div class="flex justify-between"><span class="text-mist/60">Guests</span><span><?= (int)$enq['guests'] ?></span></div>
        <div class="flex justify-between"><span class="text-mist/60">Rooms wanted</span><span><?= $rooms_needed ?></span></div>
        <div class="flex justify-between"><span class="text-mist/60">Plan</span><span class="text-gold-400"><?= e(plan_label($enq['plan'])) ?></span></div>
        <?php if (!empty($assignedRoomIds)):
          $curRooms = get_rooms_for_enquiry($pdo, $id); ?>
          <div class="pt-3 border-t border-mist/10">
            <div class="text-mist/60 mb-2">Current rooms</div>
            <?php foreach ($curRooms as $cr): ?>
              <div class="text-gold-400 text-xs">· <?= e($cr['room_number']) ?> — <?= e($cr['name']) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <p class="text-[11px] text-mist/50 mt-6 leading-relaxed">
        Every selected room is held for the entire <?= $nights ?>-night range. No other booking can be confirmed for those rooms during these dates.
      </p>
    </div>
  </div>
</div>

<script>
  const boxes = document.querySelectorAll('.room-checkbox');
  const counter = document.getElementById('room-count');
  function updateCount(){
    let n = 0;
    boxes.forEach(b => { if (b.checked) n++; });
    if (counter) counter.textContent = n;
  }
  boxes.forEach(b => b.addEventListener('change', updateCount));
  updateCount();
</script>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
