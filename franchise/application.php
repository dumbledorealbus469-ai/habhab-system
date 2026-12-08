<?php
include '../includes/helpers.php';
include '../config/db_connect.php';
require_login();
require_role(['franchisee']);

$user_id = (int) ($_SESSION['user_id'] ?? 0);

// Check if already has franchise
$stmt = $pdo->prepare("SELECT * FROM franchises WHERE owner_id = ? LIMIT 1");
$stmt->execute([$user_id]);
$existing = $stmt->fetch();

if ($existing) {
    header("Location: index.php");
    exit;
}

$error = $success = '';
$name = trim((string) ($_POST['name'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$address = trim((string) ($_POST['address'] ?? ''));

function saveSingleBusinessProof(string $fieldName, int $userId, string &$uploadErr, PDO $pdo): ?string
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        $uploadErr = "Mag-upload ng isang litrato o dokumento bilang patunay ng negosyo.";
        return null;
    }

    $file = $_FILES[$fieldName];
    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($errCode === UPLOAD_ERR_NO_FILE) {
        $uploadErr = "Mag-upload ng isang litrato o dokumento bilang patunay ng negosyo.";
        return null;
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $uploadErr = "May error sa pag-upload ng dokumento (Error {$errCode}).";
        return null;
    }

    $maxBytes = 5 * 1024 * 1024; // 5MB
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        $uploadErr = "Ang file ay dapat hindi lalampas sa 5MB.";
        return null;
    }

    $origName = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed, true)) {
        $uploadErr = "Hindi pwede ang format ng file. Gumamit ng JPG, JPEG, PNG, WEBP, o PDF.";
        return null;
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        $uploadErr = "Hindi naberipika ang na-upload na file.";
        return null;
    }

    $targetDir = __DIR__ . '/../uploads/franchise_docs';
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0777, true);
    }

    $fileName = 'proof_u' . $userId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = $targetDir . '/' . $fileName;

    if (is_dir($targetDir) && is_writable($targetDir) && @move_uploaded_file($tmpName, $destPath)) {
        @chmod($destPath, 0664);
        return 'uploads/franchise_docs/' . $fileName;
    }

    // Fallback kung Permission denied sa filesystem ng container: i-encode bilang data URI para ma-save pa rin
    $rawBytes = @file_get_contents($tmpName);
    if ($rawBytes !== false && strlen($rawBytes) > 0) {
        $mimeMap = [
            'pdf'  => 'application/pdf',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
        ];
        $mime = $mimeMap[$ext] ?? 'application/octet-stream';

        try {
            $pdo->exec("ALTER TABLE franchises MODIFY COLUMN business_permit_path LONGTEXT NULL");
        } catch (Throwable $e) {
            error_log('Alter business_permit_path to LONGTEXT notice: ' . $e->getMessage());
        }

        return 'data:' . $mime . ';base64,' . base64_encode($rawBytes);
    }

    $uploadErr = "Hindi nai-save ang dokumento sa server.";
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uploadErr = '';
    $proofPath = saveSingleBusinessProof('business_proof', $user_id, $uploadErr, $pdo);

    if ($name === '' || $address === '') {
        $error = "Punan ang mga kinakailangang patlang.";
    } elseif ($uploadErr !== '' || !$proofPath) {
        $error = $uploadErr !== '' ? $uploadErr : "Mag-upload ng isang litrato o dokumento bilang patunay ng negosyo.";
    } else {
        try {
            $colsStmt = $pdo->query("SHOW COLUMNS FROM franchises");
            $fCols = array_column($colsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

            if (!in_array('business_permit_path', $fCols, true)) {
                $colType = (strpos($proofPath, 'data:') === 0) ? 'LONGTEXT NULL' : 'VARCHAR(255) NULL';
                $pdo->exec("ALTER TABLE franchises ADD COLUMN business_permit_path {$colType}");
                $fCols[] = 'business_permit_path';
            }

            $insertData = [
                'owner_id' => $user_id,
                'name' => $name,
                'description' => $description,
                'address' => $address,
                'status' => 'pending',
            ];
            if (in_array('business_permit_path', $fCols, true)) {
                $insertData['business_permit_path'] = $proofPath;
            }

            $fields = array_keys($insertData);
            $placeholders = implode(', ', array_fill(0, count($fields), '?'));
            $stmt = $pdo->prepare(
                "INSERT INTO franchises (" . implode(', ', $fields) . ") VALUES ({$placeholders})"
            );
            $stmt->execute(array_values($insertData));

            $success = "✅ Matagumpay na naipadala ang aplikasyon at patunay ng negosyo! Hintayin lamang ang pag-apruba ng admin.";
            $name = $description = $address = '';
        } catch (PDOException $e) {
            error_log('franchise/application.php error: ' . $e->getMessage());
            $error = "❌ May naganap na error. Subukan muli.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mag-apply ng Tindahan — HabHab</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        :root {
            --bg-main: #0e0e0e;
            --bg-card: #151515;
            --bg-card-hover: #1b1b1b;
            --bg-elevated: #1f1f1f;
            --border-subtle: rgba(255, 255, 255, 0.09);
            --border-strong: rgba(216, 190, 138, 0.35);
            --text-primary: #f5f5f4;
            --text-secondary: #a1a1aa;
            --text-muted: #71717a;
            --accent: #d8be8a;
            --accent-hover: #e5cf9f;
            --accent-ink: #121212;
            --accent-soft: rgba(216, 190, 138, 0.12);
            --success: #4ade80;
            --success-bg: rgba(74, 222, 128, 0.14);
            --success-border: rgba(74, 222, 128, 0.35);
            --danger: #f87171;
            --danger-bg: rgba(239, 68, 68, 0.14);
            --danger-border: rgba(239, 68, 68, 0.35);
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        body {
            background:
                radial-gradient(circle at 18% 12%, rgba(216, 190, 138, 0.06), transparent 34%),
                var(--bg-main);
            color: var(--text-primary);
            min-height: 100vh;
            padding: 28px 16px 48px;
            margin: 0;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            line-height: 1.5;
        }

        .form-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            padding: clamp(20px, 4vw, 32px);
            max-width: 580px;
            margin: 20px auto 0;
            box-shadow: 0 18px 40px rgba(0, 0, 0, 0.38);
        }

        .form-card h2 {
            text-align: center;
            color: var(--text-primary);
            margin-bottom: 6px;
            font-size: clamp(1.2rem, 2.4vw, 1.45rem);
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .form-card h2 i {
            color: var(--accent);
        }

        .form-sub {
            text-align: center;
            color: var(--text-secondary);
            font-size: 0.82rem;
            margin-bottom: 24px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 7px;
            font-weight: 600;
            color: var(--text-primary);
            font-size: 0.84rem;
        }

        .form-group label i {
            color: var(--accent);
        }

        .form-group label span {
            color: var(--accent);
        }

        .form-group input[type="text"],
        .form-group textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            font-size: 0.88rem;
            background: var(--bg-elevated);
            color: var(--text-primary);
            transition: border-color 0.2s ease, background 0.2s ease;
        }

        .form-group input[type="text"]::placeholder,
        .form-group textarea::placeholder {
            color: var(--text-muted);
        }

        .form-group input[type="text"]:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--border-strong);
            background: var(--bg-card-hover);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 88px;
        }

        .doc-box {
            background: rgba(14, 14, 14, 0.72);
            border: 1px solid var(--border-strong);
            border-radius: 14px;
            padding: 16px;
            margin-bottom: 20px;
        }

        .doc-box-title {
            font-size: 0.9rem;
            font-weight: 800;
            color: var(--accent);
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 4px;
        }

        .doc-box-desc {
            font-size: 0.78rem;
            color: var(--text-secondary);
            margin-bottom: 12px;
        }

        .upload-item {
            background: var(--bg-elevated);
            border: 1px dashed var(--border-subtle);
            border-radius: 10px;
            padding: 12px;
        }

        .upload-item input[type="file"] {
            width: 100%;
            font-size: 0.8rem;
            color: var(--text-secondary);
            margin-top: 4px;
            cursor: pointer;
        }

        .upload-item input[type="file"]::file-selector-button {
            padding: 6px 12px;
            margin-right: 10px;
            border-radius: 8px;
            border: 1px solid var(--border-strong);
            background: var(--accent-soft);
            color: var(--accent);
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
        }

        .upload-hint {
            font-size: 0.72rem;
            color: var(--text-muted);
            margin-top: 6px;
        }

        .error-box {
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            color: var(--danger);
            padding: 12px 14px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-size: 0.84rem;
            font-weight: 600;
        }

        .success-box {
            background: var(--success-bg);
            border: 1px solid var(--success-border);
            color: var(--success);
            padding: 14px;
            border-radius: 10px;
            margin-bottom: 18px;
            text-align: center;
            font-size: 0.86rem;
            font-weight: 600;
        }

        .btn-submit {
            width: 100%;
            padding: 13px 16px;
            background: var(--accent);
            color: var(--accent-ink);
            border: 1px solid var(--accent);
            border-radius: 10px;
            font-size: 0.92rem;
            font-weight: 800;
            cursor: pointer;
            transition: background 0.2s ease, border-color 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-submit:hover {
            background: var(--accent-hover);
            border-color: var(--accent-hover);
        }

        .back-link {
            text-align: center;
            margin-top: 18px;
        }

        .back-link a {
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 0.82rem;
            font-weight: 600;
        }

        .back-link a:hover {
            color: var(--accent);
        }
    </style>
</head>
<body>
    <?php include '../includes/navbar.php'; ?>

    <div class="form-card">
        <h2><i class="fa-solid fa-store"></i> Mag-apply ng Bagong Tindahan</h2>
        <p class="form-sub">Isumite ang impormasyon ng tindahan at isang litrato o dokumento bilang patunay na legit ang negosyo.</p>

        <?php if ($error): ?>
            <div class="error-box"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="success-box">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
                <br><br>
                <a href="index.php" style="color:#4ade80; font-weight:700; text-decoration:none;">← Balik sa Dashboard</a>
            </div>
        <?php endif; ?>

        <?php if (!$success): ?>
        <form method="POST" action="" enctype="multipart/form-data">
            <div class="form-group">
                <label for="name"><i class="fa-solid fa-tag"></i> Pangalan ng Tindahan <span>*</span></label>
                <input type="text" id="name" name="name" value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>" placeholder="Hal: Jollibee — Ormoc Branch" required>
            </div>
            <div class="form-group">
                <label for="description"><i class="fa-regular fa-file-lines"></i> Maikling Paglalarawan</label>
                <textarea id="description" name="description" placeholder="Anong klase ng pagkain ang ibinibenta mo?"><?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
            <div class="form-group">
                <label for="address"><i class="fa-solid fa-location-dot"></i> Kumpletong Address ng Tindahan <span>*</span></label>
                <textarea id="address" name="address" placeholder="Hal: Rizal Street, Brgy. 1, Ormoc City, Leyte" required><?= htmlspecialchars($address, ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="doc-box">
                <div class="doc-box-title"><i class="fa-solid fa-file-shield"></i> Patunay ng Negosyo (1 Litrato o Dokumento)</div>
                <div class="doc-box-desc">Mag-upload ng isang malinaw na litrato o dokumento (Business Permit, Barangay Business Clearance, o larawan ng tindahan — JPG, PNG, WEBP, o PDF, max 5MB).</div>

                <div class="upload-item">
                    <label for="business_proof" style="margin-bottom:3px;"><i class="fa-solid fa-camera"></i> Litrato / Dokumento ng Negosyo <span>*</span></label>
                    <input type="file" id="business_proof" name="business_proof" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*" required>
                    <div class="upload-hint">Isang file lang ang kailangan bilang patunay na business owner o legit ang tindahan.</div>
                </div>
            </div>

            <button type="submit" class="btn-submit"><i class="fa-solid fa-circle-check"></i> Ipadala ang Aplikasyon</button>
        </form>
        <?php endif; ?>

        <div class="back-link">
            <a href="index.php">← Balik sa Dashboard</a>
        </div>
    </div>
</body>
</html>
