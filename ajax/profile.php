<?php
// Profile actions for the logged-in user (admin or customer):
//   update_info, change_password, upload_photo
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . "/../includes/session.php";
startPortalSession(($_GET['portal'] ?? 'admin'));
include("../config/db.php");
include("../includes/auth.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

$uid    = (int) $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

function pwError($pw) {
    if (strlen($pw) < 8)                                   return 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Z]/', $pw))                       return 'Password must contain at least one uppercase letter (A-Z).';
    if (!preg_match('/[a-z]/', $pw))                       return 'Password must contain at least one lowercase letter (a-z).';
    if (!preg_match('/[0-9]/', $pw))                       return 'Password must contain at least one number (0-9).';
    if (!preg_match('/[!@#$%^&*()\-_=+\[\]{};\':"\\\\|,.<>\/?`~]/', $pw)) return 'Password must contain at least one special character (!@#$...).';
    return null;
}

switch ($action) {

    case 'update_info':
        $full_name = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $contact   = trim($_POST['contact'] ?? '');

        if ($full_name === '') {
            echo json_encode(['status' => 'error', 'message' => 'First name is required.']); break;
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address.']); break;
        }
        if ($contact !== '' && !preg_match('/^09\d{9}$/', $contact)) {
            echo json_encode(['status' => 'error', 'message' => "Contact number must start with '09' and be exactly 11 digits."]); break;
        }

        $conn->begin_transaction();
        $stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ?, contact = ? WHERE id = ?");
        $stmt->bind_param("sssi", $full_name, $email, $contact, $uid);
        $ok=$stmt->execute();
        if ($ok && $_SESSION['role']==='user') {
            $sync=$conn->prepare("UPDATE customers SET full_name=?,email=?,contact=? WHERE user_id=?");
            $sync->bind_param('sssi',$full_name,$email,$contact,$uid); $ok=$sync->execute();
        }
        if ($ok && $conn->commit()) { $_SESSION['full_name']=$full_name; json_response(['status'=>'success','message'=>'Profile updated successfully.']); }
        $conn->rollback(); json_response(['status'=>'error','message'=>'Could not update profile.']);
        break;

    case 'change_password':
        $current = $_POST['current_pw'] ?? '';
        $new     = $_POST['new_pw'] ?? '';

        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

        if (!$row || !password_verify($current, $row['password'])) {
            echo json_encode(['status' => 'error', 'message' => 'Current password is incorrect.']); break;
        }
        if ($err = pwError($new)) {
            echo json_encode(['status' => 'error', 'message' => $err]); break;
        }
        if (password_verify($new, $row['password'])) {
            echo json_encode(['status' => 'error', 'message' => 'New password must be different from the current one.']); break;
        }

        $hash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hash, $uid);
        echo json_encode($stmt->execute()
            ? ['status' => 'success', 'message' => 'Password changed successfully.']
            : ['status' => 'error',   'message' => 'Could not change password.']);
        break;

    case 'upload_photo':
        if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            $code = $_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE;
            $msg  = ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE)
                ? 'Photo is too large (max 2MB).' : 'No file was uploaded.';
            echo json_encode(['status' => 'error', 'message' => $msg]); break;
        }
        $file = $_FILES['photo'];
        if ($file['size'] > 2 * 1024 * 1024) {
            echo json_encode(['status' => 'error', 'message' => 'Photo must be under 2MB.']); break;
        }

        // Decide the type from the file's real contents, never from the client-supplied name/type
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        if (!isset($exts[$mime]) || @getimagesize($file['tmp_name']) === false) {
            echo json_encode(['status' => 'error', 'message' => 'Only JPG, PNG, GIF or WEBP images are allowed.']); break;
        }

        $dir = __DIR__ . '/../uploads/photos/';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            echo json_encode(['status' => 'error', 'message' => 'Upload folder is missing and could not be created.']); break;
        }

        $filename = 'user_' . $uid . '_' . time() . '.' . $exts[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . $filename)) {
            echo json_encode(['status' => 'error', 'message' => 'Could not save the photo. Check that uploads/photos is writable.']); break;
        }

        // Remove the previous photo so the folder doesn't fill up with orphans
        $stmt = $conn->prepare("SELECT profile_photo FROM users WHERE id = ?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $old = $stmt->get_result()->fetch_assoc()['profile_photo'] ?? '';

        $stmt = $conn->prepare("UPDATE users SET profile_photo = ? WHERE id = ?");
        $stmt->bind_param("si", $filename, $uid);
        if ($stmt->execute()) {
            if ($old && basename($old) === $old && is_file($dir . $old)) @unlink($dir . $old);
            echo json_encode(['status' => 'success', 'message' => 'Photo updated.', 'filename' => $filename]);
        } else {
            @unlink($dir . $filename);
            echo json_encode(['status' => 'error', 'message' => 'Could not save photo to your profile.']);
        }
        break;

    default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
}
