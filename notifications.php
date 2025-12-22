<?php
require_once 'includes/config.php';

// Access: allow logged-in janitors/admins for POST AJAX actions; otherwise redirect
if (!isLoggedIn()) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    } else {
        header('Location: admin-login.php');
        exit;
    }
}

// Escape helper
function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Helper: check if column/table exists (PDO or mysqli)
 */
function column_exists_in_table($table, $column) {
    global $pdo, $conn;
    try {
        if (isset($pdo) && $pdo instanceof PDO) {
            $r = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
            return ($r && $r->rowCount() > 0);
        } else {
            $r = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '" . $conn->real_escape_string($column) . "'");
            return ($r && $r->num_rows > 0);
        }
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Ensure notifications table has is_archived column (optional).
 * If column missing, attempt to add it (best-effort; ignore errors).
 */
function ensure_notifications_archived_column() {
    global $pdo, $conn;
    try {
        if (!column_exists_in_table('notifications', 'is_archived')) {
            $alter = "ALTER TABLE notifications ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0";
            if (isset($pdo) && $pdo instanceof PDO) {
                $pdo->exec($alter);
                // add index
                $pdo->exec("ALTER TABLE notifications ADD INDEX (is_archived)");
            } else {
                $conn->query($alter);
                $conn->query("ALTER TABLE notifications ADD INDEX (is_archived)");
            }
        }
    } catch (Exception $e) {
        // ignore any errors - column is optional for systems that don't want archiving
    }
}

// Try to ensure column exists so archived functionality works when supported
ensure_notifications_archived_column();

/**
 * Notes:
 * - Synthetic notifications (auto-generated fallbacks from bins/janitors/contact tables)
 *   have been removed per your request.
 * - This file only shows DB-backed notifications (notifications table).
 * - mark_read now requires notification_id (no implicit creation).
 * - bin_cleaned is kept (it inserts a real DB notification when a janitor reports cleaning).
 */

// --------------------
// AJAX action handlers
// --------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $action = $_POST['action'];

        // Mark all as read (applies to currently visible set; if archived param sent, client should call appropriate endpoint)
        if ($action === 'mark_all_read') {
            if (isset($_POST['archived']) && $_POST['archived'] === '1') {
                // mark archived notifications as read
                if (isset($pdo) && $pdo instanceof PDO) {
                    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE COALESCE(is_archived,0) = 1");
                    $stmt->execute();
                } else {
                    $conn->query("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE COALESCE(is_archived,0) = 1");
                }
            } else {
                if (isset($pdo) && $pdo instanceof PDO) {
                    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE COALESCE(is_archived,0) = 0");
                    $stmt->execute();
                } else {
                    $conn->query("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE COALESCE(is_archived,0) = 0");
                }
            }
            echo json_encode(['success' => true, 'message' => 'All notifications marked as read']);
            exit;
        }

        // Archive all (archive active/unarchived notifications)
        if ($action === 'archive_all') {
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("UPDATE notifications SET is_archived = 1 WHERE COALESCE(is_archived,0) = 0");
                $stmt->execute();
            } else {
                $conn->query("UPDATE notifications SET is_archived = 1 WHERE COALESCE(is_archived,0) = 0");
            }
            echo json_encode(['success' => true, 'message' => 'All notifications archived']);
            exit;
        }

        // Mark single notification read (requires notification_id)
        if ($action === 'mark_read') {
            if (empty($_POST['notification_id'])) {
                throw new Exception('Missing notification_id');
            }
            $id = (int)$_POST['notification_id'];
            if ($id <= 0) throw new Exception('Invalid notification id');

            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE notification_id = ?");
                $stmt->execute([$id]);
            } else {
                $stmt = $conn->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE notification_id = ?");
                if (!$stmt) throw new Exception($conn->error);
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
            }

            echo json_encode(['success' => true, 'message' => 'Notification marked as read', 'notification_id' => $id]);
            exit;
        }

        // Archive single notification
        if ($action === 'archive') {
            if (empty($_POST['notification_id'])) {
                throw new Exception('Missing notification_id');
            }
            $id = (int)$_POST['notification_id'];
            if ($id <= 0) throw new Exception('Invalid notification id');

            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("UPDATE notifications SET is_archived = 1 WHERE notification_id = ?");
                $stmt->execute([$id]);
            } else {
                $stmt = $conn->prepare("UPDATE notifications SET is_archived = 1 WHERE notification_id = ?");
                if (!$stmt) throw new Exception($conn->error);
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
            }

            echo json_encode(['success' => true, 'message' => 'Notification archived', 'notification_id' => $id]);
            exit;
        }

        // Unarchive single notification
        if ($action === 'unarchive') {
            if (empty($_POST['notification_id'])) {
                throw new Exception('Missing notification_id');
            }
            $id = (int)$_POST['notification_id'];
            if ($id <= 0) throw new Exception('Invalid notification id');

            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("UPDATE notifications SET is_archived = 0 WHERE notification_id = ?");
                $stmt->execute([$id]);
            } else {
                $stmt = $conn->prepare("UPDATE notifications SET is_archived = 0 WHERE notification_id = ?");
                if (!$stmt) throw new Exception($conn->error);
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
            }

            echo json_encode(['success' => true, 'message' => 'Notification unarchived', 'notification_id' => $id]);
            exit;
        }

        // Bin cleaned: create admin-visible notification (not marked read)
        if ($action === 'bin_cleaned') {
            $bin_id = isset($_POST['bin_id']) && $_POST['bin_id'] !== '' ? intval($_POST['bin_id']) : null;
            if (!$bin_id) throw new Exception('Missing bin_id');

            $janitor_id = isset($_POST['janitor_id']) && $_POST['janitor_id'] !== '' ? intval($_POST['janitor_id']) : null;
            if (empty($janitor_id) && function_exists('isJanitor') && isJanitor()) {
                $janitor_id = function_exists('getCurrentUserId') ? (int)getCurrentUserId() : null;
            }

            // Look up bin code and janitor name for nicer message
            $bin_code = null;
            $janitor_name = null;
            if (isset($pdo) && $pdo instanceof PDO) {
                $st = $pdo->prepare("SELECT bin_code FROM bins WHERE bin_id = ? LIMIT 1");
                $st->execute([$bin_id]);
                $b = $st->fetch(PDO::FETCH_ASSOC);
                if ($b) $bin_code = $b['bin_code'] ?? null;

                if ($janitor_id) {
                    $stj = $pdo->prepare("SELECT CONCAT(first_name, ' ', last_name) AS name, email FROM janitors WHERE janitor_id = ? LIMIT 1");
                    $stj->execute([$janitor_id]);
                    $jr = $stj->fetch(PDO::FETCH_ASSOC);
                    if ($jr) $janitor_name = trim($jr['name'] ?: ($jr['email'] ?? 'Janitor #' . $janitor_id));
                }
            } else {
                $res = $conn->query("SELECT bin_code FROM bins WHERE bin_id = " . intval($bin_id) . " LIMIT 1");
                if ($res && $r = $res->fetch_assoc()) $bin_code = $r['bin_code'] ?? null;
                if ($janitor_id) {
                    if ($stj = $conn->prepare("SELECT CONCAT(first_name, ' ', last_name) AS name, email FROM janitors WHERE janitor_id = ? LIMIT 1")) {
                        $stj->bind_param("i", $janitor_id);
                        $stj->execute();
                        $jr = $stj->get_result()->fetch_assoc();
                        if ($jr) $janitor_name = trim($jr['name'] ?: ($jr['email'] ?? 'Janitor #' . $janitor_id));
                        $stj->close();
                    }
                }
            }

            $binDisplay = $bin_code ? "Bin {$bin_code}" : "Bin #{$bin_id}";
            $janitorDisplay = $janitor_name ? $janitor_name : ($janitor_id ? "Janitor #{$janitor_id}" : 'A janitor');

            $title = "Bin cleaned: {$binDisplay}";
            $message = "{$janitorDisplay} cleaned {$binDisplay}.";

            if (isset($pdo) && $pdo instanceof PDO) {
                $ins = $pdo->prepare("
                    INSERT INTO notifications (admin_id, janitor_id, bin_id, notification_type, title, message, is_read, created_at)
                    VALUES (NULL, :janitor_id, :bin_id, 'success', :title, :message, 0, NOW())
                ");
                $ins->execute([
                    ':janitor_id' => $janitor_id,
                    ':bin_id' => $bin_id,
                    ':title' => $title,
                    ':message' => $message
                ]);
                $newId = (int)$pdo->lastInsertId();
            } else {
                $titleEsc = $conn->real_escape_string($title);
                $msgEsc = $conn->real_escape_string($message);
                $binVal = intval($bin_id);
                $janVal = $janitor_id ? intval($janitor_id) : 'NULL';
                $sql = "INSERT INTO notifications (admin_id, janitor_id, bin_id, notification_type, title, message, is_read, created_at)
                        VALUES (NULL, " . ($janVal === 'NULL' ? 'NULL' : $janVal) . ", {$binVal}, 'success', '{$titleEsc}', '{$msgEsc}', 0, NOW())";
                $conn->query($sql);
                $newId = $conn->insert_id ?? null;
            }

            echo json_encode(['success' => true, 'message' => 'Bin cleaned notification created', 'notification_id' => $newId]);
            exit;
        }

        // Delete single notification
        if ($action === 'delete') {
            if (empty($_POST['notification_id'])) {
                throw new Exception('Missing notification_id');
            }
            $id = (int)$_POST['notification_id'];
            if ($id <= 0) throw new Exception('Invalid notification id');

            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("DELETE FROM notifications WHERE notification_id = ?");
                $stmt->execute([$id]);
            } else {
                $stmt = $conn->prepare("DELETE FROM notifications WHERE notification_id = ?");
                if (!$stmt) throw new Exception($conn->error);
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
            }

            echo json_encode(['success' => true, 'message' => 'Notification deleted', 'notification_id' => $id]);
            exit;
        }

        // Clear all notifications (delete) - unchanged (deletes all rows)
        if ($action === 'clear_all') {
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("DELETE FROM notifications");
                $stmt->execute();
            } else {
                $conn->query("DELETE FROM notifications");
            }
            echo json_encode(['success' => true, 'message' => 'All notifications cleared']);
            exit;
        }

        throw new Exception('Unknown action');
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// New: lightweight GET JSON endpoint for polling (supports archived filter)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'fetch') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $out = [];
        $archivedFilter = (isset($_GET['archived']) && $_GET['archived'] === '1') ? 1 : 0;

        $hasNotificationsTable = false;
        if (isset($pdo) && $pdo instanceof PDO) {
            $r = $pdo->query("SHOW TABLES LIKE 'notifications'");
            $hasNotificationsTable = ($r && $r->rowCount() > 0);
        } else {
            $r = $conn->query("SHOW TABLES LIKE 'notifications'");
            $hasNotificationsTable = ($r && $r->num_rows > 0);
        }

        if ($hasNotificationsTable) {
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("
                    SELECT
                        n.notification_id,
                        n.admin_id,
                        n.janitor_id,
                        n.bin_id,
                        n.notification_type,
                        n.title,
                        n.message,
                        n.is_read,
                        COALESCE(n.is_archived,0) AS is_archived,
                        n.created_at,
                        b.bin_code,
                        CONCAT(j.first_name, ' ', j.last_name) AS janitor_name
                    FROM notifications n
                    LEFT JOIN bins b ON n.bin_id = b.bin_id
                    LEFT JOIN janitors j ON n.janitor_id = j.janitor_id
                    WHERE COALESCE(n.is_archived,0) = :arch
                    ORDER BY n.created_at DESC
                    LIMIT 100
                ");
                $stmt->execute([':arch' => $archivedFilter]);
                $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            } else {
                $arch = intval($archivedFilter);
                $rows = [];
                $res = $conn->query("
                    SELECT
                        n.notification_id,
                        n.admin_id,
                        n.janitor_id,
                        n.bin_id,
                        n.notification_type,
                        n.title,
                        n.message,
                        n.is_read,
                        COALESCE(n.is_archived,0) AS is_archived,
                        n.created_at,
                        b.bin_code,
                        CONCAT(j.first_name, ' ', j.last_name) AS janitor_name
                    FROM notifications n
                    LEFT JOIN bins b ON n.bin_id = b.bin_id
                    LEFT JOIN janitors j ON n.janitor_id = j.janitor_id
                    WHERE COALESCE(n.is_archived,0) = {$arch}
                    ORDER BY n.created_at DESC
                    LIMIT 100
                ");
                if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
            }

            foreach ($rows as $r) {
                $out[] = [
                    'notification_id'   => isset($r['notification_id']) ? (int)$r['notification_id'] : null,
                    'admin_id'          => isset($r['admin_id']) ? (int)$r['admin_id'] : null,
                    'janitor_id'        => isset($r['janitor_id']) ? (int)$r['janitor_id'] : null,
                    'bin_id'            => isset($r['bin_id']) ? (int)$r['bin_id'] : null,
                    'notification_type' => $r['notification_type'] ?? 'info',
                    'title'             => $r['title'] ?? '',
                    'message'           => $r['message'] ?? '',
                    'is_read'           => isset($r['is_read']) ? (int)$r['is_read'] : 0,
                    'is_archived'       => isset($r['is_archived']) ? (int)$r['is_archived'] : 0,
                    'created_at'        => $r['created_at'] ?? null,
                    'bin_code'          => $r['bin_code'] ?? null,
                    'janitor_name'      => $r['janitor_name'] ?? null
                ];
            }
        }

        echo json_encode(['success' => true, 'notifications' => $out, 'archived' => $archivedFilter]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// --------------------
// Load DB-backed notifications only (no synthetic fallbacks)
// Supports archived filter via ?archived=1
// --------------------
$notifications = [];
$archivedView = (isset($_GET['archived']) && $_GET['archived'] === '1') ? 1 : 0;
try {
    $hasNotificationsTable = false;
    if (isset($pdo) && $pdo instanceof PDO) {
        $r = $pdo->query("SHOW TABLES LIKE 'notifications'");
        $hasNotificationsTable = ($r && $r->rowCount() > 0);
    } else {
        $r = $conn->query("SHOW TABLES LIKE 'notifications'");
        $hasNotificationsTable = ($r && $r->num_rows > 0);
    }

    if ($hasNotificationsTable) {
        if (isset($pdo) && $pdo instanceof PDO) {
            $stmt = $pdo->prepare("
                SELECT
                    n.notification_id,
                    n.admin_id,
                    n.janitor_id,
                    n.bin_id,
                    n.notification_type,
                    n.title,
                    n.message,
                    n.is_read,
                    COALESCE(n.is_archived,0) AS is_archived,
                    n.created_at,
                    n.read_at,
                    b.bin_code,
                    CONCAT(j.first_name, ' ', j.last_name) AS janitor_name
                FROM notifications n
                LEFT JOIN bins b ON n.bin_id = b.bin_id
                LEFT JOIN janitors j ON n.janitor_id = j.janitor_id
                WHERE COALESCE(n.is_archived,0) = :arch
                ORDER BY n.created_at DESC
                LIMIT 1000
            ");
            $stmt->execute([':arch' => $archivedView]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $adminStmt = $pdo->prepare("SELECT * FROM admins WHERE admin_id = ? LIMIT 1");
            foreach ($rows as $row) {
                $row['admin_name'] = null;
                if (!empty($row['admin_id'])) {
                    try {
                        $adminStmt->execute([(int)$row['admin_id']]);
                        $adminRow = $adminStmt->fetch(PDO::FETCH_ASSOC);
                        if ($adminRow) {
                            if (!empty($adminRow['username'])) $row['admin_name'] = $adminRow['username'];
                            elseif (!empty($adminRow['first_name']) || !empty($adminRow['last_name'])) $row['admin_name'] = trim(($adminRow['first_name'] ?? '') . ' ' . ($adminRow['last_name'] ?? ''));
                            elseif (!empty($adminRow['name'])) $row['admin_name'] = $adminRow['name'];
                            else $row['admin_name'] = 'Admin #' . ($adminRow['admin_id'] ?? $row['admin_id']);
                        }
                    } catch (Exception $e) {
                        $row['admin_name'] = 'Admin #' . (int)$row['admin_id'];
                    }
                }
                $notifications[] = $row;
            }
        } else {
            $arch = intval($archivedView);
            $res = $conn->query("
                SELECT
                    n.notification_id,
                    n.admin_id,
                    n.janitor_id,
                    n.bin_id,
                    n.notification_type,
                    n.title,
                    n.message,
                    n.is_read,
                    COALESCE(n.is_archived,0) AS is_archived,
                    n.created_at,
                    n.read_at,
                    b.bin_code,
                    CONCAT(j.first_name, ' ', j.last_name) AS janitor_name
                FROM notifications n
                LEFT JOIN bins b ON n.bin_id = b.bin_id
                LEFT JOIN janitors j ON n.janitor_id = j.janitor_id
                WHERE COALESCE(n.is_archived,0) = {$arch}
                ORDER BY n.created_at DESC
                LIMIT 1000
            ");
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $row['admin_name'] = null;
                    if (!empty($row['admin_id'])) {
                        if ($stmtA = $conn->prepare("SELECT * FROM admins WHERE admin_id = ? LIMIT 1")) {
                            $stmtA->bind_param("i", $row['admin_id']);
                            $stmtA->execute();
                            $r2 = $stmtA->get_result()->fetch_assoc();
                            if ($r2) {
                                if (!empty($r2['username'])) $row['admin_name'] = $r2['username'];
                                elseif (!empty($r2['first_name']) || !empty($r2['last_name'])) $row['admin_name'] = trim(($r2['first_name'] ?? '') . ' ' . ($r2['last_name'] ?? ''));
                                elseif (!empty($r2['name'])) $row['admin_name'] = $r2['name'];
                                else $row['admin_name'] = 'Admin #' . ($r2['admin_id'] ?? $row['admin_id']);
                            }
                            $stmtA->close();
                        }
                    }
                    $notifications[] = $row;
                }
            }
        }
    }
} catch (Exception $e) {
    error_log("[notifications] error loading DB notifications: " . $e->getMessage());
    $notifications = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Notifications - Trashbin Admin</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/janitor-dashboard.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    #notifToastContainer { position: fixed; top: 1rem; right: 1rem; z-index: 2000; }
    .table-light td { opacity: 0.9; }
  </style>
</head>
<body>
<?php include_once __DIR__ . '/includes/header-admin.php'; ?>

<div class="dashboard">
  <div class="background-circle background-circle-1"></div>
  <div class="background-circle background-circle-2"></div>
  <div class="background-circle background-circle-3"></div>

  <!-- Restored full sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header d-none d-md-block"><h6 class="sidebar-title">Menu</h6></div>
    <a href="admin-dashboard.php" class="sidebar-item"><i class="fa-solid fa-chart-pie"></i><span>Dashboard</span></a>
    <a href="bins.php" class="sidebar-item"><i class="fa-solid fa-trash-alt"></i><span>Bins</span></a>
    <a href="janitors.php" class="sidebar-item"><i class="fa-solid fa-users"></i><span>Maintenance Staff</span></a>
    <a href="reports.php" class="sidebar-item"><i class="fa-solid fa-chart-line"></i><span>Reports</span></a>
    <a href="notifications.php" class="sidebar-item active"><i class="fa-solid fa-bell"></i><span>Notifications</span></a>
    <a href="profile.php" class="sidebar-item"><i class="fa-solid fa-user"></i><span>My Profile</span></a>
  </aside>

  <main class="content">
    <div class="section-header d-flex justify-content-between align-items-start">
      <div>
        <h1 class="page-title">Notifications & Logs</h1>
        <p class="page-subtitle">System notifications and activity logs</p>
      </div>

      <!-- Buttons: Mark All Read | Archive All | Archived (toggle) | Clear All -->
      <div class="d-flex gap-2 align-items-center">
        <button class="btn btn-sm btn-outline-secondary" id="markAllReadBtn"><i class="fas fa-check-double me-1"></i>Mark All as Read</button>
        <button class="btn btn-sm btn-outline-warning" id="archiveAllBtn"><i class="fas fa-box-archive me-1"></i>Archive All</button>

        <!-- Archived toggle placed near Clear All (as requested) -->
        <button class="btn btn-sm btn-outline-info" id="viewArchivedBtn"><i class="fas fa-archive me-1"></i>Archived</button>

        <button class="btn btn-sm btn-outline-danger" id="clearNotificationsBtn"><i class="fas fa-trash-alt me-1"></i>Clear All</button>
      </div>
    </div>

    <div id="notifToastContainer" aria-live="polite" aria-atomic="true"></div>

    <div class="card mt-3">
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table mb-0">
            <thead>
              <tr>
                <th>Time</th>
                <th>Type</th>
                <th>Title</th>
                <th class="d-none d-md-table-cell">Message</th>
                <th class="d-none d-lg-table-cell">Target</th>
                <th class="text-end">Action</th>
              </tr>
            </thead>
            <tbody id="notificationsTableBody">
              <?php if (empty($notifications)): ?>
                <tr><td colspan="6" class="text-center py-4 text-muted">No notifications found</td></tr>
              <?php else: foreach ($notifications as $n):
                $time = $n['created_at'] ?? null;
                $timeDisplay = $time ? e(date('Y-m-d H:i', strtotime($time))) : '-';
                $type = e($n['notification_type'] ?? 'info');
                $title = e($n['title'] ?? '');
                $message = e($n['message'] ?? '');
                $target = '-';
                if (!empty($n['bin_id'])) {
                  $target = e($n['bin_code'] ?? ("Bin #{$n['bin_id']}"));
                } elseif (!empty($n['janitor_id'])) {
                  $target = e($n['janitor_name'] ?? ("Janitor #{$n['janitor_id']}"));
                } elseif (!empty($n['admin_id'])) {
                  $target = e($n['admin_name'] ?? ("Admin #{$n['admin_id']}"));
                }
                $nid = !empty($n['notification_id']) ? (int)$n['notification_id'] : null;
                $isRead = (int)($n['is_read'] ?? 0) === 1;
                $isArchived = (int)($n['is_archived'] ?? 0) === 1;
              ?>
              <tr class="<?php echo $isRead ? 'table-light' : ''; ?>" data-id="<?php echo $nid ?? ''; ?>">
                <td><?php echo $timeDisplay; ?></td>
                <td><?php echo ucfirst($type); echo $isArchived ? ' <small class="text-muted">(archived)</small>' : ''; ?></td>
                <td><?php echo $title; ?></td>
                <td class="d-none d-md-table-cell"><small class="text-muted"><?php echo $message; ?></small></td>
                <td class="d-none d-lg-table-cell"><?php echo $target; ?></td>
                <td class="text-end">
                  <?php if ($nid !== null && !$isRead): ?>
                    <button class="btn btn-sm btn-success mark-read-btn me-2" data-id="<?php echo $nid; ?>"><i class="fas fa-check me-1"></i>Read</button>
                    <button class="btn btn-sm btn-outline-danger delete-btn" data-id="<?php echo $nid; ?>"><i class="fas fa-trash-alt me-1"></i>Delete</button>
                  <?php elseif ($nid !== null && $isRead): ?>
                    <span class="text-muted small">Read</span>
                    <button class="btn btn-sm btn-outline-danger ms-2 delete-btn" data-id="<?php echo $nid; ?>"><i class="fas fa-trash-alt me-1"></i>Delete</button>
                  <?php else: ?>
                    <span class="text-muted small">—</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </main>
</div>

<?php include_once __DIR__ . '/includes/footer-admin.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="js/bootstrap.bundle.min.js"></script>
<script>
(function() {
  let viewingArchived = <?php echo $archivedView ? 'true' : 'false'; ?>;

  function showToast(msg, type = 'info') {
    const id = 'toast-' + Math.random().toString(36).slice(2, 9);
    const bg = { info: 'bg-info text-white', success: 'bg-success text-white', danger: 'bg-danger text-white', warning: 'bg-warning text-dark' }[type] || 'bg-secondary text-white';
    const html = `<div id="${id}" class="toast ${bg}" role="status" data-bs-delay="3000"><div class="d-flex"><div class="toast-body">${msg}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div></div>`;
    $('#notifToastContainer').append(html);
    const el = document.getElementById(id);
    new bootstrap.Toast(el).show();
    el.addEventListener('hidden.bs.toast', function(){ el.remove(); });
  }

  // UI: initialize Archived button state
  function updateArchivedButtonUI() {
    const $btn = $('#viewArchivedBtn');
    if (viewingArchived) {
      $btn.removeClass('btn-outline-info').addClass('btn-outline-secondary').text('Archived (Viewing)');
      // when viewing archived, we hide Archive All (since it's for active) and change Mark All Read to operate on archived if needed
      $('#archiveAllBtn').hide();
      $('#markAllReadBtn').data('archived', '1');
    } else {
      $btn.removeClass('btn-outline-secondary').addClass('btn-outline-info').html('<i class="fas fa-archive me-1"></i>Archived');
      $('#archiveAllBtn').show();
      $('#markAllReadBtn').data('archived', '0');
    }
  }
  updateArchivedButtonUI();

  // Mark single notification (requires data-id)
  $(document).on('click', '.mark-read-btn', function () {
    const $btn = $(this);
    const id = $btn.data('id') || '';
    if (!id) {
      showToast('Notification id missing', 'warning');
      return;
    }
    $btn.prop('disabled', true).text('Marking...');
    $.post('notifications.php', { action: 'mark_read', notification_id: id }, function(resp) {
      if (resp && resp.success) {
        const $row = $btn.closest('tr');
        $row.addClass('table-light');
        $row.find('.mark-read-btn').remove();
        showToast(resp.message || 'Marked as read', 'success');
      } else {
        showToast((resp && resp.message) ? resp.message : 'Failed to mark', 'danger');
        $btn.prop('disabled', false).html('<i class="fas fa-check me-1"></i>Read');
      }
    }, 'json').fail(function(xhr) {
      const msg = xhr && xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Server error';
      showToast(msg, 'danger');
      $btn.prop('disabled', false).html('<i class="fas fa-check me-1"></i>Read');
    });
  });

  // Delete
  $(document).on('click', '.delete-btn', function() {
    const $btn = $(this);
    const id = $btn.data('id');
    if (!id) return showToast('Cannot delete', 'warning');
    if (!confirm('Delete this notification?')) return;
    $btn.prop('disabled', true).text('Deleting...');
    $.post('notifications.php', { action: 'delete', notification_id: id }, function(r) {
      if (r && r.success) {
        $btn.closest('tr').fadeOut(200, function(){ $(this).remove(); });
        showToast('Deleted', 'success');
      } else {
        showToast((r && r.message) ? r.message : 'Failed', 'danger');
        $btn.prop('disabled', false).html('<i class="fas fa-trash-alt me-1"></i>Delete');
      }
    }, 'json').fail(function(xhr) {
      const msg = xhr && xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Server error';
      showToast(msg, 'danger');
      $btn.prop('disabled', false).html('<i class="fas fa-trash-alt me-1"></i>Delete');
    });
  });

  // Mark all as read (applies to active or archived depending on viewing state)
  $('#markAllReadBtn').on('click', function() {
    if (!confirm('Mark all as read?')) return;
    const $btn = $(this);
    const archivedFlag = viewingArchived ? '1' : '0';
    $btn.prop('disabled', true).text('Marking all...');
    $.post('notifications.php', { action: 'mark_all_read', archived: archivedFlag }, function(r) {
      if (r && r.success) {
        $('#notificationsTableBody tr').each(function() {
          $(this).addClass('table-light');
          $(this).find('.mark-read-btn').remove();
        });
        showToast('All notifications marked as read', 'success');
      } else {
        showToast((r && r.message) ? r.message : 'Failed', 'danger');
      }
    }, 'json').always(function(){ $btn.prop('disabled', false).html('<i class="fas fa-check-double me-1"></i>Mark All as Read'); });
  });

  // Archive All (archives active/unarchived notifications)
  $('#archiveAllBtn').on('click', function() {
    if (!confirm('Archive all current (active) notifications?')) return;
    const $btn = $(this);
    $btn.prop('disabled', true).text('Archiving...');
    $.post('notifications.php', { action: 'archive_all' }, function(r) {
      if (r && r.success) {
        // remove active rows from UI; when polling runs it will respect the viewingArchived state
        $('#notificationsTableBody').html('<tr><td colspan="6" class="text-center py-4 text-muted">No notifications found</td></tr>');
        showToast('All notifications archived', 'info');
      } else {
        showToast((r && r.message) ? r.message : 'Failed', 'danger');
      }
    }, 'json').always(function(){ $btn.prop('disabled', false).html('<i class="fas fa-box-archive me-1"></i>Archive All'); });
  });

  // Clear all (deletes everything)
  $('#clearNotificationsBtn').on('click', function() {
    if (!confirm('Clear all notifications? This will delete them permanently.')) return;
    const $btn = $(this);
    $btn.prop('disabled', true).text('Clearing...');
    $.post('notifications.php', { action: 'clear_all' }, function(r) {
      if (r && r.success) {
        $('#notificationsTableBody').html('<tr><td colspan="6" class="text-center py-4 text-muted">No notifications found</td></tr>');
        showToast('Notifications cleared', 'success');
      } else {
        showToast((r && r.message) ? r.message : 'Failed', 'danger');
      }
    }, 'json').always(function(){ $btn.prop('disabled', false).html('<i class="fas fa-trash-alt me-1"></i>Clear All'); });
  });

  // Toggle Archived view (button placed near Clear All)
  $('#viewArchivedBtn').on('click', function(e){
    e.preventDefault();
    viewingArchived = !viewingArchived;
    updateArchivedButtonUI();
    // refresh notifications immediately with archived filter
    refreshNotifications();
  });

  // Auto-refresh / poller will include archived filter
  function refreshNotifications() {
    const archivedParam = viewingArchived ? '1' : '0';
    $.getJSON('notifications.php', { action: 'fetch', archived: archivedParam })
      .done(function(resp) {
        if (!resp || !resp.success || !Array.isArray(resp.notifications)) return;
        const $tbody = $('#notificationsTableBody');
        if (resp.notifications.length === 0) {
          $tbody.html('<tr><td colspan="6" class="text-center py-4 text-muted">No notifications found</td></tr>');
          return;
        }
        const rows = resp.notifications.map(function(n){
          const isRead = parseInt(n.is_read || 0, 10) === 1;
          const isArchived = parseInt(n.is_archived || 0, 10) === 1;
          const time = n.created_at ? new Date(n.created_at).toLocaleString() : '-';
          let target = '-';
          if (n.bin_id) target = n.bin_code ? n.bin_code : 'Bin #' + n.bin_id;
          else if (n.janitor_id) target = n.janitor_name ? n.janitor_name : 'Janitor #' + n.janitor_id;
          else if (n.admin_id) target = 'Admin #' + (n.admin_id || '');
          const badgeType = (n.notification_type || 'info').charAt(0).toUpperCase() + (n.notification_type || 'info').slice(1);
          const actions = !isRead
            ? '<button class="btn btn-sm btn-success mark-read-btn me-2" data-id="'+n.notification_id+'"><i class="fas fa-check me-1"></i>Read</button><button class="btn btn-sm btn-outline-danger delete-btn" data-id="'+n.notification_id+'"><i class="fas fa-trash-alt me-1"></i>Delete</button>'
            : '<span class="text-muted small">Read</span><button class="btn btn-sm btn-outline-danger ms-2 delete-btn" data-id="'+n.notification_id+'"><i class="fas fa-trash-alt me-1"></i>Delete</button>';
          const archivedLabel = isArchived ? ' <small class="text-muted">(archived)</small>' : '';
          return '<tr class="'+(isRead ? 'table-light' : '')+'" data-id="'+n.notification_id+'">'
            + '<td>' + $('<div>').text(time).html() + '</td>'
            + '<td>' + $('<div>').text(badgeType).html() + (isArchived ? ' <small class="text-muted">(archived)</small>' : '') + '</td>'
            + '<td>' + $('<div>').text(n.title || '').html() + '</td>'
            + '<td class="d-none d-md-table-cell"><small class="text-muted">' + $('<div>').text(n.message || '').html() + '</small></td>'
            + '<td class="d-none d-lg-table-cell">' + $('<div>').text(target).html() + '</td>'
            + '<td class="text-end">' + actions + '</td>'
            + '</tr>';
        }).join('');
        $tbody.html(rows);
      })
      .fail(function(){ /* silent - will retry on next interval */ });
  }

  // initial load + poll every 5 seconds
  $(document).ready(function(){
    updateArchivedButtonUI();
    refreshNotifications();
    setInterval(refreshNotifications, 5000);
  });

})();
</script>

<!-- Fallback wiring: ensure notification bell works correctly -->
<script>
  document.addEventListener('DOMContentLoaded', function() {
    try {
      const notifBtn = document.getElementById('notificationsBtn');
      if (notifBtn) {
        notifBtn.addEventListener('click', function(e) {
          e.preventDefault();
          if (typeof openNotificationsModal === 'function') openNotificationsModal(e);
          else if (typeof showModalById === 'function') showModalById('notificationsModal');
        });
      }
    } catch (err) {
      console.warn('Header fallback handlers error', err);
    }
  });
</script>

</body>
</html>