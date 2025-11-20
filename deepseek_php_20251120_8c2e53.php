<?php
/**
 * موقع رفع الملفات المتقدم
 * Advanced File Upload System
 * إصدار: 3.0 | Version: 3.0
 */

// إعدادات النظام
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('upload_max_filesize', '1024M');
ini_set('post_max_size', '1024M');
ini_set('max_execution_time', 300);
ini_set('max_input_time', 300);

// إعدادات التطبيق
define('UPLOAD_DIR', 'uploads/');
define('CHUNK_SIZE', 5 * 1024 * 1024); // 5MB لكل قطعة
define('MAX_FILE_SIZE', 1024 * 1024 * 1024); // 1GB كحد أقصى
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'txt', 'zip', 'rar', 'mp4', 'mp3', 'avi', 'mov']);

// إنشاء مجلد التحميل إذا لم يكن موجوداً
if (!file_exists(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0777, true);
}

// فئة إدارة التحميل
class AdvancedUploader {
    private $uploadDir;
    private $chunkSize;
    private $maxFileSize;
    private $allowedExtensions;
    
    public function __construct($uploadDir, $chunkSize, $maxFileSize, $allowedExtensions) {
        $this->uploadDir = $uploadDir;
        $this->chunkSize = $chunkSize;
        $this->maxFileSize = $maxFileSize;
        $this->allowedExtensions = $allowedExtensions;
    }
    
    // التحقق من امتداد الملف
    private function isAllowedExtension($filename) {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return in_array($extension, $this->allowedExtensions);
    }
    
    // تحميل الملفات العادية
    public function uploadFile($file) {
        $response = [
            'success' => false,
            'message' => '',
            'filename' => '',
            'size' => 0
        ];
        
        try {
            // التحقق من وجود أخطاء
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new Exception($this->getUploadError($file['error']));
            }
            
            // التحقق من حجم الملف
            if ($file['size'] > $this->maxFileSize) {
                throw new Exception("حجم الملف يتجاوز الحد المسموح به: " . $this->formatBytes($this->maxFileSize));
            }
            
            // التحقق من الامتداد
            if (!$this->isAllowedExtension($file['name'])) {
                throw new Exception("نوع الملف غير مسموح به");
            }
            
            // إنشاء اسم فريد للملف
            $filename = $this->generateUniqueFilename($file['name']);
            $filepath = $this->uploadDir . $filename;
            
            // نقل الملف
            if (move_uploaded_file($file['tmp_name'], $filepath)) {
                $response['success'] = true;
                $response['message'] = "تم رفع الملف بنجاح";
                $response['filename'] = $filename;
                $response['size'] = $file['size'];
                $response['url'] = $filepath;
            } else {
                throw new Exception("فشل في حفظ الملف");
            }
        } catch (Exception $e) {
            $response['message'] = $e->getMessage();
        }
        
        return $response;
    }
    
    // تحميل الملفات المجزأة
    public function uploadChunkedFile($chunkData) {
        $response = [
            'success' => false,
            'message' => '',
            'filename' => '',
            'size' => 0,
            'nextChunk' => 0
        ];
        
        try {
            $fileId = $chunkData['fileId'];
            $chunkIndex = $chunkData['chunkIndex'];
            $totalChunks = $chunkData['totalChunks'];
            $filename = $chunkData['filename'];
            $chunk = $_FILES['chunk'];
            
            // التحقق من الامتداد
            if (!$this->isAllowedExtension($filename)) {
                throw new Exception("نوع الملف غير مسموح به");
            }
            
            // إنشاء مجلد مؤقت للملفات المجزأة
            $tempDir = $this->uploadDir . 'temp/' . $fileId . '/';
            if (!file_exists($tempDir)) {
                mkdir($tempDir, 0777, true);
            }
            
            // حفظ القطعة
            $chunkPath = $tempDir . $chunkIndex;
            if (!move_uploaded_file($chunk['tmp_name'], $chunkPath)) {
                throw new Exception("فشل في حفظ قطعة الملف");
            }
            
            // إذا كانت هذه هي القطعة الأخيرة، قم بدمج القطع
            if ($chunkIndex == $totalChunks - 1) {
                $finalFilename = $this->generateUniqueFilename($filename);
                $finalPath = $this->uploadDir . $finalFilename;
                
                if ($this->mergeChunks($tempDir, $finalPath, $totalChunks)) {
                    $response['success'] = true;
                    $response['message'] = "تم رفع الملف بنجاح";
                    $response['filename'] = $finalFilename;
                    $response['size'] = filesize($finalPath);
                    $response['url'] = $finalPath;
                    
                    // تنظيف الملفات المؤقتة
                    $this->cleanupTemp($tempDir);
                } else {
                    throw new Exception("فشل في دمج قطع الملف");
                }
            } else {
                $response['success'] = true;
                $response['message'] = "تم رفع القطعة بنجاح";
                $response['nextChunk'] = $chunkIndex + 1;
            }
        } catch (Exception $e) {
            $response['message'] = $e->getMessage();
        }
        
        return $response;
    }
    
    // دمج القطع
    private function mergeChunks($tempDir, $finalPath, $totalChunks) {
        $finalFile = fopen($finalPath, 'wb');
        if (!$finalFile) {
            return false;
        }
        
        for ($i = 0; $i < $totalChunks; $i++) {
            $chunkPath = $tempDir . $i;
            if (!file_exists($chunkPath)) {
                fclose($finalFile);
                return false;
            }
            
            $chunkFile = fopen($chunkPath, 'rb');
            if (!$chunkFile) {
                fclose($finalFile);
                return false;
            }
            
            stream_copy_to_stream($chunkFile, $finalFile);
            fclose($chunkFile);
        }
        
        fclose($finalFile);
        return true;
    }
    
    // تنظيف الملفات المؤقتة
    private function cleanupTemp($tempDir) {
        $files = glob($tempDir . '*');
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($tempDir);
    }
    
    // إنشاء اسم فريد للملف
    private function generateUniqueFilename($originalName) {
        $extension = pathinfo($originalName, PATHINFO_EXTENSION);
        $name = pathinfo($originalName, PATHINFO_FILENAME);
        $timestamp = time();
        $random = bin2hex(random_bytes(8));
        return $name . '_' . $timestamp . '_' . $random . '.' . $extension;
    }
    
    // الحصول على رسالة الخطأ
    private function getUploadError($errorCode) {
        switch ($errorCode) {
            case UPLOAD_ERR_INI_SIZE:
                return "حجم الملف يتجاوز الحد المسموح به في السيرفر";
            case UPLOAD_ERR_FORM_SIZE:
                return "حجم الملف يتجاوز الحد المسموح به في النموذج";
            case UPLOAD_ERR_PARTIAL:
                return "تم رفع جزء من الملف فقط";
            case UPLOAD_ERR_NO_FILE:
                return "لم يتم رفع أي ملف";
            case UPLOAD_ERR_NO_TMP_DIR:
                return "المجلد المؤقت غير موجود";
            case UPLOAD_ERR_CANT_WRITE:
                return "فشل في كتابة الملف على القرص";
            case UPLOAD_ERR_EXTENSION:
                return "تم إيقاف الرفع بواسطة إضافة PHP";
            default:
                return "خطأ غير معروف أثناء الرفع";
        }
    }
    
    // تنسيق حجم الملف
    private function formatBytes($bytes, $precision = 2) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
    
    // الحصول على قائمة الملفات المرفوعة
    public function getUploadedFiles() {
        $files = [];
        $items = scandir($this->uploadDir);
        
        foreach ($items as $item) {
            if ($item != '.' && $item != '..' && $item != 'temp' && is_file($this->uploadDir . $item)) {
                $filepath = $this->uploadDir . $item;
                $files[] = [
                    'name' => $item,
                    'size' => filesize($filepath),
                    'size_formatted' => $this->formatBytes(filesize($filepath)),
                    'modified' => filemtime($filepath),
                    'url' => $filepath
                ];
            }
        }
        
        // ترتيب الملفات من الأحدث إلى الأقدم
        usort($files, function($a, $b) {
            return $b['modified'] - $a['modified'];
        });
        
        return $files;
    }
    
    // حذف الملف
    public function deleteFile($filename) {
        $filepath = $this->uploadDir . $filename;
        if (file_exists($filepath) {
            return unlink($filepath);
        }
        return false;
    }
}

// إنشاء كائن التحميل
$uploader = new AdvancedUploader(UPLOAD_DIR, CHUNK_SIZE, MAX_FILE_SIZE, ALLOWED_EXTENSIONS);

// معالجة الطلبات
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'upload':
                if (isset($_FILES['file'])) {
                    echo json_encode($uploader->uploadFile($_FILES['file']));
                }
                break;
                
            case 'upload_chunk':
                if (isset($_FILES['chunk'])) {
                    echo json_encode($uploader->uploadChunkedFile([
                        'fileId' => $_POST['fileId'],
                        'chunkIndex' => (int)$_POST['chunkIndex'],
                        'totalChunks' => (int)$_POST['totalChunks'],
                        'filename' => $_POST['filename']
                    ]));
                }
                break;
                
            case 'delete':
                if (isset($_POST['filename'])) {
                    $result = $uploader->deleteFile($_POST['filename']);
                    echo json_encode(['success' => $result, 'message' => $result ? 'تم حذف الملف بنجاح' : 'فشل في حذف الملف']);
                }
                break;
                
            case 'list_files':
                echo json_encode($uploader->getUploadedFiles());
                break;
        }
    }
    exit;
}

// واجهة HTML
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام رفع الملفات المتقدم</title>
    <style>
        :root {
            --primary: #4361ee;
            --primary-dark: #3a56d4;
            --secondary: #7209b7;
            --success: #4cc9f0;
            --danger: #f72585;
            --dark: #212529;
            --light: #f8f9fa;
            --gray: #6c757d;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: var(--dark);
            min-height: 100vh;
            padding: 20px;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
            color: white;
        }
        
        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }
        
        .header p {
            font-size: 1.2rem;
            opacity: 0.9;
        }
        
        .card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            padding: 25px;
            margin-bottom: 25px;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.15);
        }
        
        .card-title {
            font-size: 1.5rem;
            margin-bottom: 20px;
            color: var(--primary);
            border-bottom: 2px solid var(--light);
            padding-bottom: 10px;
        }
        
        .upload-area {
            border: 3px dashed var(--primary);
            border-radius: 10px;
            padding: 40px 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: rgba(67, 97, 238, 0.05);
            margin-bottom: 20px;
        }
        
        .upload-area:hover, .upload-area.dragover {
            background: rgba(67, 97, 238, 0.1);
            border-color: var(--secondary);
        }
        
        .upload-area i {
            font-size: 3rem;
            color: var(--primary);
            margin-bottom: 15px;
        }
        
        .upload-area h3 {
            margin-bottom: 10px;
            color: var(--primary);
        }
        
        .upload-area p {
            color: var(--gray);
            margin-bottom: 15px;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 25px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 50px;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            transition: all 0.3s;
            text-decoration: none;
            box-shadow: 0 4px 15px rgba(67, 97, 238, 0.3);
        }
        
        .btn:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(67, 97, 238, 0.4);
        }
        
        .btn-success {
            background: var(--success);
            box-shadow: 0 4px 15px rgba(76, 201, 240, 0.3);
        }
        
        .btn-success:hover {
            background: #3ab8dd;
            box-shadow: 0 6px 20px rgba(76, 201, 240, 0.4);
        }
        
        .btn-danger {
            background: var(--danger);
            box-shadow: 0 4px 15px rgba(247, 37, 133, 0.3);
        }
        
        .btn-danger:hover {
            background: #e01a6e;
            box-shadow: 0 6px 20px rgba(247, 37, 133, 0.4);
        }
        
        .file-input {
            display: none;
        }
        
        .progress-container {
            margin-top: 20px;
            display: none;
        }
        
        .progress-bar {
            height: 10px;
            background: #e9ecef;
            border-radius: 5px;
            overflow: hidden;
            margin-bottom: 10px;
        }
        
        .progress {
            height: 100%;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
            width: 0%;
            transition: width 0.3s;
        }
        
        .progress-text {
            text-align: center;
            font-size: 0.9rem;
            color: var(--gray);
        }
        
        .files-list {
            margin-top: 30px;
        }
        
        .file-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            border-bottom: 1px solid #eee;
            transition: background 0.3s;
        }
        
        .file-item:hover {
            background: #f8f9fa;
        }
        
        .file-info {
            display: flex;
            align-items: center;
            flex: 1;
        }
        
        .file-icon {
            width: 40px;
            height: 40px;
            background: var(--primary);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-left: 15px;
            color: white;
            font-weight: bold;
        }
        
        .file-details {
            flex: 1;
        }
        
        .file-name {
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .file-meta {
            font-size: 0.85rem;
            color: var(--gray);
        }
        
        .file-actions {
            display: flex;
            gap: 10px;
        }
        
        .action-btn {
            background: none;
            border: none;
            cursor: pointer;
            font-size: 1.2rem;
            color: var(--gray);
            transition: color 0.3s;
        }
        
        .action-btn:hover {
            color: var(--primary);
        }
        
        .delete-btn:hover {
            color: var(--danger);
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--gray);
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 25px;
            border-radius: 10px;
            color: white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            z-index: 1000;
            transform: translateX(150%);
            transition: transform 0.4s;
        }
        
        .notification.show {
            transform: translateX(0);
        }
        
        .notification.success {
            background: var(--success);
        }
        
        .notification.error {
            background: var(--danger);
        }
        
        .stats {
            display: flex;
            justify-content: space-around;
            text-align: center;
            margin-top: 20px;
        }
        
        .stat-item {
            padding: 15px;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: var(--gray);
            margin-top: 5px;
        }
        
        @media (max-width: 768px) {
            .header h1 {
                font-size: 2rem;
            }
            
            .file-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .file-actions {
                margin-top: 10px;
                align-self: flex-end;
            }
            
            .stats {
                flex-direction: column;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-cloud-upload-alt"></i> نظام رفع الملفات المتقدم</h1>
            <p>رفع سريع وآمن للملفات مع دعم الملفات الضخمة</p>
        </div>
        
        <div class="card">
            <h2 class="card-title">رفع ملف جديد</h2>
            
            <div class="upload-area" id="uploadArea">
                <i class="fas fa-file-upload"></i>
                <h3>اسحب وأفلت الملفات هنا</h3>
                <p>أو انقر لاختيار الملفات</p>
                <p class="file-size-limit">الحد الأقصى لحجم الملف: 1GB</p>
                <button class="btn" id="browseBtn">استعرض الملفات</button>
                <input type="file" id="fileInput" class="file-input" multiple>
            </div>
            
            <div class="progress-container" id="progressContainer">
                <div class="progress-bar">
                    <div class="progress" id="progressBar"></div>
                </div>
                <div class="progress-text" id="progressText">0%</div>
            </div>
            
            <div class="stats">
                <div class="stat-item">
                    <div class="stat-value" id="totalFiles">0</div>
                    <div class="stat-label">الملفات المرفوعة</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value" id="totalSize">0 MB</div>
                    <div class="stat-label">إجمالي الحجم</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value" id="serverSpace">∞</div>
                    <div class="stat-label">مساحة متاحة</div>
                </div>
            </div>
        </div>
        
        <div class="card">
            <h2 class="card-title">الملفات المرفوعة</h2>
            
            <div class="files-list" id="filesList">
                <div class="empty-state" id="emptyState">
                    <i class="fas fa-folder-open"></i>
                    <h3>لا توجد ملفات مرفوعة بعد</h3>
                    <p>ابدأ برفع أول ملف لك</p>
                </div>
            </div>
        </div>
    </div>
    
    <div class="notification" id="notification"></div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // عناصر DOM
            const uploadArea = document.getElementById('uploadArea');
            const fileInput = document.getElementById('fileInput');
            const browseBtn = document.getElementById('browseBtn');
            const progressContainer = document.getElementById('progressContainer');
            const progressBar = document.getElementById('progressBar');
            const progressText = document.getElementById('progressText');
            const filesList = document.getElementById('filesList');
            const emptyState = document.getElementById('emptyState');
            const notification = document.getElementById('notification');
            const totalFiles = document.getElementById('totalFiles');
            const totalSize = document.getElementById('totalSize');
            
            // تحميل قائمة الملفات عند بدء التشغيل
            loadFilesList();
            
            // أحداث الرفع
            browseBtn.addEventListener('click', () => fileInput.click());
            
            fileInput.addEventListener('change', function(e) {
                if (this.files.length > 0) {
                    uploadFiles(this.files);
                }
            });
            
            // سحب وإفلات الملفات
            uploadArea.addEventListener('dragover', function(e) {
                e.preventDefault();
                this.classList.add('dragover');
            });
            
            uploadArea.addEventListener('dragleave', function() {
                this.classList.remove('dragover');
            });
            
            uploadArea.addEventListener('drop', function(e) {
                e.preventDefault();
                this.classList.remove('dragover');
                
                if (e.dataTransfer.files.length > 0) {
                    uploadFiles(e.dataTransfer.files);
                }
            });
            
            // رفع الملفات
            function uploadFiles(files) {
                for (let i = 0; i < files.length; i++) {
                    const file = files[i];
                    
                    // التحقق من حجم الملف
                    if (file.size > <?php echo MAX_FILE_SIZE; ?>) {
                        showNotification('حجم الملف يتجاوز الحد المسموح به (1GB)', 'error');
                        continue;
                    }
                    
                    // تحديد طريقة الرفع (عادي أو مجزأ)
                    if (file.size > <?php echo CHUNK_SIZE; ?>) {
                        uploadFileInChunks(file);
                    } else {
                        uploadFile(file);
                    }
                }
            }
            
            // رفع الملفات العادية
            function uploadFile(file) {
                const formData = new FormData();
                formData.append('action', 'upload');
                formData.append('file', file);
                
                showProgress(true);
                
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showNotification(data.message, 'success');
                        loadFilesList();
                    } else {
                        showNotification(data.message, 'error');
                    }
                    showProgress(false);
                })
                .catch(error => {
                    showNotification('خطأ في الاتصال بالخادم', 'error');
                    showProgress(false);
                });
            }
            
            // رفع الملفات المجزأة
            function uploadFileInChunks(file) {
                const CHUNK_SIZE = <?php echo CHUNK_SIZE; ?>;
                const totalChunks = Math.ceil(file.size / CHUNK_SIZE);
                const fileId = generateFileId();
                let chunkIndex = 0;
                
                showProgress(true);
                progressText.textContent = `جاري تجزئة الملف... (0/${totalChunks})`;
                
                function uploadNextChunk() {
                    const start = chunkIndex * CHUNK_SIZE;
                    const end = Math.min(start + CHUNK_SIZE, file.size);
                    const chunk = file.slice(start, end);
                    
                    const formData = new FormData();
                    formData.append('action', 'upload_chunk');
                    formData.append('fileId', fileId);
                    formData.append('chunkIndex', chunkIndex);
                    formData.append('totalChunks', totalChunks);
                    formData.append('filename', file.name);
                    formData.append('chunk', chunk);
                    
                    fetch('', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            const progress = Math.round((chunkIndex + 1) / totalChunks * 100);
                            progressBar.style.width = `${progress}%`;
                            progressText.textContent = `جاري الرفع... ${progress}% (${chunkIndex + 1}/${totalChunks})`;
                            
                            if (data.nextChunk !== undefined) {
                                chunkIndex = data.nextChunk;
                                uploadNextChunk();
                            } else {
                                showProgress(false);
                                showNotification(data.message, 'success');
                                loadFilesList();
                            }
                        } else {
                            showProgress(false);
                            showNotification(data.message, 'error');
                        }
                    })
                    .catch(error => {
                        showProgress(false);
                        showNotification('خطأ في الاتصال بالخادم', 'error');
                    });
                }
                
                uploadNextChunk();
            }
            
            // إنشاء معرف فريد للملف
            function generateFileId() {
                return 'file_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            }
            
            // إظهار/إخفاء شريط التقدم
            function showProgress(show) {
                progressContainer.style.display = show ? 'block' : 'none';
                if (!show) {
                    progressBar.style.width = '0%';
                    progressText.textContent = '0%';
                }
            }
            
            // تحميل قائمة الملفات
            function loadFilesList() {
                const formData = new FormData();
                formData.append('action', 'list_files');
                
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(files => {
                    renderFilesList(files);
                    updateStats(files);
                })
                .catch(error => {
                    console.error('Error loading files:', error);
                });
            }
            
            // عرض قائمة الملفات
            function renderFilesList(files) {
                if (files.length === 0) {
                    emptyState.style.display = 'block';
                    filesList.innerHTML = '';
                    filesList.appendChild(emptyState);
                    return;
                }
                
                emptyState.style.display = 'none';
                
                let html = '';
                files.forEach(file => {
                    const fileExtension = file.name.split('.').pop().toUpperCase();
                    const modifiedDate = new Date(file.modified * 1000).toLocaleString('ar-SA');
                    
                    html += `
                    <div class="file-item">
                        <div class="file-info">
                            <div class="file-icon">${fileExtension}</div>
                            <div class="file-details">
                                <div class="file-name">${file.name}</div>
                                <div class="file-meta">
                                    ${file.size_formatted} • ${modifiedDate}
                                </div>
                            </div>
                        </div>
                        <div class="file-actions">
                            <a href="${file.url}" download="${file.name}" class="action-btn" title="تحميل">
                                <i class="fas fa-download"></i>
                            </a>
                            <button class="action-btn delete-btn" onclick="deleteFile('${file.name}')" title="حذف">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                    `;
                });
                
                filesList.innerHTML = html;
            }
            
            // تحديث الإحصائيات
            function updateStats(files) {
                totalFiles.textContent = files.length;
                
                const totalSizeBytes = files.reduce((sum, file) => sum + file.size, 0);
                const totalSizeMB = (totalSizeBytes / (1024 * 1024)).toFixed(2);
                totalSize.textContent = `${totalSizeMB} MB`;
            }
            
            // حذف الملف
            window.deleteFile = function(filename) {
                if (!confirm('هل أنت متأكد من حذف هذا الملف؟')) {
                    return;
                }
                
                const formData = new FormData();
                formData.append('action', 'delete');
                formData.append('filename', filename);
                
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showNotification(data.message, 'success');
                        loadFilesList();
                    } else {
                        showNotification(data.message, 'error');
                    }
                })
                .catch(error => {
                    showNotification('خطأ في الاتصال بالخادم', 'error');
                });
            }
            
            // إظهار الإشعارات
            function showNotification(message, type) {
                notification.textContent = message;
                notification.className = `notification ${type}`;
                notification.classList.add('show');
                
                setTimeout(() => {
                    notification.classList.remove('show');
                }, 5000);
            }
        });
    </script>
</body>
</html>