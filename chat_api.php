<?php
session_start();
header('Content-Type: application/json');
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// Auto-create messages table if missing
$conn->query("CREATE TABLE IF NOT EXISTS messages (
  id INT(11) NOT NULL AUTO_INCREMENT,
  sender_id INT(11) NOT NULL,
  receiver_id INT(11) DEFAULT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY sender_id (sender_id),
  KEY receiver_id (receiver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$action = $_REQUEST['action'] ?? '';

// ── GET CONTACTS ─────────────────────────────────────────────────────────────
if ($action === 'contacts') {
    $search = trim($_GET['search'] ?? '');
    
    $sql = "SELECT u.id, u.username, u.role, u.profile_pic,
                   COALESCE(s.student_name, l.lecturer_name, u.username) AS display_name,
                   COALESCE(s.regno, 'Lecturer') AS sub_info
            FROM users u
            LEFT JOIN students s ON u.id = s.user_id
            LEFT JOIN lecturers l ON u.id = l.user_id
            WHERE u.id != ?";
    
    if ($search !== '') {
        $sql .= " AND (s.student_name LIKE ? OR l.lecturer_name LIKE ? OR u.username LIKE ? OR s.regno LIKE ?)";
    }
    $sql .= " ORDER BY display_name ASC";
    
    $stmt = $conn->prepare($sql);
    if ($search !== '') {
        $searchTerm = '%' . $search . '%';
        $stmt->bind_param("issss", $user_id, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
    } else {
        $stmt->bind_param("i", $user_id);
    }
    $stmt->execute();
    $contacts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Attach unread counts & last message for each contact
    foreach ($contacts as &$c) {
        $c_id = (int)$c['id'];
        
        // Count unread
        $u_stmt = $conn->prepare("SELECT COUNT(*) as unread FROM messages WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
        $u_stmt->bind_param("ii", $c_id, $user_id);
        $u_stmt->execute();
        $c['unread'] = (int)$u_stmt->get_result()->fetch_assoc()['unread'];
        $u_stmt->close();

        // Last message
        $lm_stmt = $conn->prepare(
            "SELECT message, created_at FROM messages
             WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
             ORDER BY id DESC LIMIT 1"
        );
        $lm_stmt->bind_param("iiii", $user_id, $c_id, $c_id, $user_id);
        $lm_stmt->execute();
        $last_msg = $lm_stmt->get_result()->fetch_assoc();
        $lm_stmt->close();

        $c['last_message'] = $last_msg ? $last_msg['message'] : '';
        $c['last_time'] = $last_msg ? date('h:i A', strtotime($last_msg['created_at'])) : '';
    }

    echo json_encode(['success' => true, 'contacts' => $contacts]);
    exit;
}

// ── FETCH MESSAGES ───────────────────────────────────────────────────────────
if ($action === 'fetch') {
    $receiver_id = isset($_GET['receiver_id']) ? (int)$_GET['receiver_id'] : 0;
    
    if ($receiver_id > 0) {
        // Direct messages
        $stmt = $conn->prepare(
            "SELECT m.*, u.username, u.profile_pic,
                    COALESCE(s.student_name, l.lecturer_name, u.username) AS sender_name
             FROM messages m
             JOIN users u ON m.sender_id = u.id
             LEFT JOIN students s ON u.id = s.user_id
             LEFT JOIN lecturers l ON u.id = l.user_id
             WHERE (m.sender_id = ? AND m.receiver_id = ?)
                OR (m.sender_id = ? AND m.receiver_id = ?)
             ORDER BY m.id ASC"
        );
        $stmt->bind_param("iiii", $user_id, $receiver_id, $receiver_id, $user_id);
        $stmt->execute();
        $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Mark incoming messages as read
        $upd = $conn->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
        $upd->bind_param("ii", $receiver_id, $user_id);
        $upd->execute();
        $upd->close();
    } else {
        // Group / General Chat (receiver_id is 0 or NULL)
        $stmt = $conn->prepare(
            "SELECT m.*, u.username, u.profile_pic, u.role,
                    COALESCE(s.student_name, l.lecturer_name, u.username) AS sender_name
             FROM messages m
             JOIN users u ON m.sender_id = u.id
             LEFT JOIN students s ON u.id = s.user_id
             LEFT JOIN lecturers l ON u.id = l.user_id
             WHERE m.receiver_id IS NULL OR m.receiver_id = 0
             ORDER BY m.id ASC"
        );
        $stmt->execute();
        $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    // Format fields
    foreach ($messages as &$m) {
        $m['is_mine'] = ((int)$m['sender_id'] === $user_id);
        $m['formatted_time'] = date('h:i A', strtotime($m['created_at']));
    }

    echo json_encode(['success' => true, 'messages' => $messages]);
    exit;
}

// ── SEND MESSAGE ─────────────────────────────────────────────────────────────
if ($action === 'send') {
    $receiver_id = isset($_POST['receiver_id']) && $_POST['receiver_id'] !== '' ? (int)$_POST['receiver_id'] : null;
    if ($receiver_id === 0) $receiver_id = null;
    
    $message = trim($_POST['message'] ?? '');

    if ($message === '') {
        echo json_encode(['error' => 'Message content cannot be empty']);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message) VALUES (?, ?, ?)");
    $stmt->bind_param("iis", $user_id, $receiver_id, $message);
    
    if ($stmt->execute()) {
        $msg_id = $conn->insert_id;
        $stmt->close();
        echo json_encode(['success' => true, 'id' => $msg_id]);
    } else {
        echo json_encode(['error' => 'Failed to send message']);
    }
    exit;
}

// ── TOTAL UNREAD COUNT ───────────────────────────────────────────────────────
if ($action === 'unread_count') {
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM messages WHERE receiver_id = ? AND is_read = 0");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $unread = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();

    echo json_encode(['success' => true, 'unread' => $unread]);
    exit;
}

echo json_encode(['error' => 'Invalid action']);
?>
