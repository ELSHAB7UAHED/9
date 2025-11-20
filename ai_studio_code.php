<?php
/**
 * ULTRA MODERN CHUNKED FILE UPLOADER
 * Developed specifically to be Robust, Fast, and Aesthetic.
 * All Logic (PHP, HTML, CSS, JS) contained in this single file.
 */

// ============================================================================
// 1. PHP BACKEND LOGIC (Handle Chunks & Saving)
// ============================================================================

// إعدادات السيرفر لضمان عدم توقف السكربت
@ini_set('max_execution_time', 0); // وقت غير محدود
@ini_set('memory_limit', '256M');

// اسم مجلد الرفع
$uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';

// إنشاء المجلد إذا لم يكن موجوداً
if (!file_exists($uploadDir)) {
    if (!mkdir($uploadDir, 0777, true)) {
        die("Error: Failed to create 'uploads' directory. Check permissions.");
    }
}

// معالجة طلبات AJAX للرفع
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // استجابة JSON
    header('Content-Type: application/json');

    try {
        // التحقق من وجود الملف
        if (!isset($_FILES['file_data']) || $_FILES['file_data']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Upload error or no file sent.');
        }

        // استقبال البيانات
        $fileName = isset($_POST['file_name']) ? basename($_POST['file_name']) : 'unknown_file';
        // تنظيف اسم الملف من الرموز الغريبة لضمان الأمان
        $fileName = preg_replace('/[^A-Za-z0-9._-]/', '_', $fileName);
        
        $chunkIndex = isset($_POST['chunk_index']) ? (int)$_POST['chunk_index'] : 0;
        $totalChunks = isset($_POST['total_chunks']) ? (int)$_POST['total_chunks'] : 1;

        // مسار الملف المؤقت (أثناء التجميع) والنهائي
        $tempFilePath = $uploadDir . DIRECTORY_SEPARATOR . $fileName . '.part';
        $finalFilePath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

        // قراءة محتوى الجزء المرفوع
        $chunkContent = file_get_contents($_FILES['file_data']['tmp_name']);
        if ($chunkContent === false) {
            throw new Exception('Failed to read chunk content.');
        }

        // كتابة الجزء في الملف (Append mode)
        // إذا كان الجزء الأول، نفتح الملف للكتابة من جديد، وإلا للإضافة
        $mode = ($chunkIndex === 0) ? 'wb' : 'ab';
        $handle = fopen($tempFilePath, $mode);
        
        if (!$handle) {
            throw new Exception('Failed to open output file.');
        }
        
        fwrite($handle, $chunkContent);
        fclose($handle);

        // التحقق هل انتهينا من كل الأجزاء؟
        if ($chunkIndex === $totalChunks - 1) {
            // إعادة تسمية الملف من .part إلى الاسم الأصلي
            // إذا كان الملف موجوداً مسبقاً، نقوم بإضافة رقم عشوائي لاسمه لمنع الاستبدال
            if (file_exists($finalFilePath)) {
                $pathInfo = pathinfo($finalFilePath);
                $finalFilePath = $pathInfo['dirname'] . DIRECTORY_SEPARATOR . $pathInfo['filename'] . '_' . time() . '.' . $pathInfo['extension'];
            }
            
            rename($tempFilePath, $finalFilePath);
            
            echo json_encode([
                'status' => 'success',
                'message' => 'File upload completed successfully.',
                'progress' => 100,
                'completed' => true,
                'path' => basename($finalFilePath)
            ]);
        } else {
            // ما زال هناك أجزاء
            echo json_encode([
                'status' => 'success',
                'message' => 'Chunk uploaded.',
                'progress' => round((($chunkIndex + 1) / $totalChunks) * 100),
                'completed' => false
            ]);
        }

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit; // إنهاء التنفيذ لعدم طباعة HTML
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Titanium Uploader | Local Server</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@300;500;700&family=Roboto+Mono:wght@400;700&display=swap" rel="stylesheet">
    
    <style>
        /* 
           =========================================
           2. CSS STYLING (Modern, Dark, Glass)
           =========================================
        */
        :root {
            --bg-color: #0f0c29;
            --bg-gradient: linear-gradient(to right, #24243e, #302b63, #0f0c29);
            --glass-bg: rgba(255, 255, 255, 0.05);
            --glass-border: rgba(255, 255, 255, 0.1);
            --primary: #00d2ff;
            --secondary: #3a7bd5;
            --success: #00ff87;
            --text: #ffffff;
            --text-muted: #a0a0a0;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; outline: none; }
        
        body {
            font-family: 'Rajdhani', sans-serif;
            background: var(--bg-gradient);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            overflow-x: hidden;
        }

        /* Background Animation */
        .bg-shapes {
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            z-index: -1;
            overflow: hidden;
        }
        .shape {
            position: absolute;
            filter: blur(80px);
            opacity: 0.4;
            animation: float 10s infinite ease-in-out;
        }
        .shape-1 { width: 400px; height: 400px; background: var(--primary); top: -10%; left: -10%; }
        .shape-2 { width: 300px; height: 300px; background: var(--secondary); bottom: -10%; right: -10%; animation-delay: 2s;}
        
        @keyframes float {
            0%, 100% { transform: translateY(0) scale(1); }
            50% { transform: translateY(20px) scale(1.1); }
        }

        /* Container */
        .container {
            width: 90%;
            max-width: 900px;
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            transition: transform 0.3s ease;
        }

        header {
            text-align: center;
            margin-bottom: 40px;
        }
        header h1 {
            font-size: 3rem;
            font-weight: 700;
            background: linear-gradient(to right, var(--primary), var(--success));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 2px;
        }
        header p {
            color: var(--text-muted);
            font-size: 1.1rem;
            font-family: 'Roboto Mono', monospace;
        }

        /* Drop Zone */
        .drop-zone {
            width: 100%;
            height: 250px;
            border: 2px dashed var(--secondary);
            border-radius: 15px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: rgba(0,0,0,0.2);
            position: relative;
            overflow: hidden;
        }
        .drop-zone:hover, .drop-zone.drag-over {
            border-color: var(--success);
            background: rgba(0, 255, 135, 0.05);
            transform: scale(1.01);
        }
        .drop-zone svg {
            width: 64px;
            height: 64px;
            fill: var(--primary);
            margin-bottom: 20px;
            transition: transform 0.3s;
        }
        .drop-zone:hover svg {
            transform: translateY(-10px);
        }
        .drop-zone-text {
            font-size: 1.2rem;
            font-weight: 500;
        }
        .drop-zone-sub {
            font-size: 0.9rem;
            color: var(--text-muted);
            margin-top: 5px;
        }
        #fileInput { display: none; }

        /* File List */
        .file-list {
            margin-top: 30px;
            max-height: 400px;
            overflow-y: auto;
        }
        /* Scrollbar */
        .file-list::-webkit-scrollbar { width: 6px; }
        .file-list::-webkit-scrollbar-track { background: rgba(0,0,0,0.1); }
        .file-list::-webkit-scrollbar-thumb { background: var(--secondary); border-radius: 3px; }

        .file-item {
            background: rgba(255,255,255,0.03);
            border: 1px solid var(--glass-border);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            animation: slideIn 0.4s ease-out;
        }
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .file-icon {
            width: 40px;
            height: 40px;
            background: var(--bg-gradient);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-weight: bold;
            color: var(--primary);
        }
        .file-info {
            flex-grow: 1;
            min-width: 200px;
        }
        .file-name {
            font-weight: 600;
            display: block;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 300px;
        }
        .file-size {
            font-size: 0.8rem;
            color: var(--text-muted);
            font-family: 'Roboto Mono', monospace;
        }
        
        /* Progress Bar */
        .progress-container {
            width: 100%;
            height: 6px;
            background: rgba(255,255,255,0.1);
            border-radius: 3px;
            margin-top: 10px;
            overflow: hidden;
            position: relative;
        }
        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, var(--primary), var(--success));
            width: 0%;
            transition: width 0.2s linear;
            box-shadow: 0 0 10px var(--primary);
        }
        .status-text {
            font-size: 0.85rem;
            margin-left: 15px;
            min-width: 60px;
            text-align: right;
            font-family: 'Roboto Mono', monospace;
        }
        
        .status-pending { color: var(--text-muted); }
        .status-uploading { color: var(--primary); animation: pulse 1.5s infinite; }
        .status-success { color: var(--success); }
        .status-error { color: #ff4b4b; }

        @keyframes pulse {
            0% { opacity: 0.5; }
            50% { opacity: 1; }
            100% { opacity: 0.5; }
        }

        /* Footer / Stats */
        .stats {
            margin-top: 20px;
            text-align: center;
            font-size: 0.9rem;
            color: var(--text-muted);
            border-top: 1px solid var(--glass-border);
            padding-top: 10px;
        }

    </style>
</head>
<body>

    <div class="bg-shapes">
        <div class="shape shape-1"></div>
        <div class="shape shape-2"></div>
    </div>

    <div class="container">
        <header>
            <h1>Titanium Transfer</h1>
            <p>Secure High-Speed LAN File Server</p>
        </header>

        <!-- منطقة الرفع -->
        <div class="drop-zone" id="dropZone">
            <svg viewBox="0 0 24 24">
                <path d="M19.35 10.04C18.67 6.59 15.64 4 12 4 9.11 4 6.6 5.64 5.35 8.04 2.34 8.36 0 10.91 0 14c0 3.31 2.69 6 6 6h13c2.76 0 5-2.24 5-5 0-2.64-2.05-4.78-4.65-4.96zM14 13v4h-4v-4H7l5-5 5 5h-3z"/>
            </svg>
            <span class="drop-zone-text">Drag & Drop files here</span>
            <span class="drop-zone-sub">or click to browse</span>
            <input type="file" id="fileInput" multiple>
        </div>

        <!-- قائمة الملفات -->
        <div class="file-list" id="fileList">
            <!-- سيتم إضافة العناصر هنا بواسطة JS -->
        </div>

        <div class="stats">
            Server Ready &bull; Chunked Uploads Active &bull; Limitless Size
        </div>
    </div>

    <script>
        /* 
           =========================================
           3. JAVASCRIPT LOGIC (Chunking & UI)
           =========================================
        */
        
        // إعدادات التجزئة
        const CHUNK_SIZE = 2 * 1024 * 1024; // 2MB per chunk (ممتاز للشبكات لضمان عدم التقطيع)
        const MAX_RETRIES = 3; // عدد محاولات إعادة الرفع في حال الفشل

        const dropZone = document.getElementById('dropZone');
        const fileInput = document.getElementById('fileInput');
        const fileList = document.getElementById('fileList');

        // تفعيل الزر المخفي عند النقر
        dropZone.addEventListener('click', () => fileInput.click());

        // أحداث السحب والإفلات
        dropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropZone.classList.add('drag-over');
        });
        dropZone.addEventListener('dragleave', () => {
            dropZone.classList.remove('drag-over');
        });
        dropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropZone.classList.remove('drag-over');
            handleFiles(e.dataTransfer.files);
        });

        fileInput.addEventListener('change', () => {
            handleFiles(fileInput.files);
            fileInput.value = ''; // إعادة تعيين
        });

        // دالة معالجة الملفات
        function handleFiles(files) {
            Array.from(files).forEach(file => {
                uploadFile(file);
            });
        }

        // تنسيق حجم الملف للقراءة
        function formatSize(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        // الدالة الرئيسية للرفع (Core Upload Logic)
        async function uploadFile(file) {
            // إنشاء عنصر واجهة المستخدم للملف
            const fileId = 'file-' + Date.now() + Math.floor(Math.random() * 1000);
            const ui = createFileUI(file, fileId);
            
            const totalChunks = Math.ceil(file.size / CHUNK_SIZE);
            let chunkIndex = 0;
            let retries = 0;

            // دالة رفع جزء واحد
            const uploadChunk = async () => {
                const start = chunkIndex * CHUNK_SIZE;
                const end = Math.min(start + CHUNK_SIZE, file.size);
                const blob = file.slice(start, end);

                const formData = new FormData();
                formData.append('file_data', blob, file.name); // Sending blob with name
                formData.append('file_name', file.name);
                formData.append('chunk_index', chunkIndex);
                formData.append('total_chunks', totalChunks);

                try {
                    const response = await fetch('', { // Post to same file
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.status === 'success') {
                        // تحديث شريط التقدم
                        const percent = result.progress;
                        updateUIProgress(ui, percent, 'Uploading...');
                        
                        chunkIndex++;
                        retries = 0; // Reset retries on success

                        if (chunkIndex < totalChunks) {
                            // رفع الجزء التالي
                            uploadChunk(); 
                        } else {
                            // انتهى الرفع
                            updateUIProgress(ui, 100, 'Completed');
                            ui.element.querySelector('.status-text').classList.add('status-success');
                            ui.element.querySelector('.status-text').classList.remove('status-uploading');
                        }
                    } else {
                        throw new Error(result.message);
                    }
                } catch (error) {
                    console.error(error);
                    if (retries < MAX_RETRIES) {
                        retries++;
                        // انتظار قصير ثم إعادة المحاولة
                        setTimeout(uploadChunk, 1000); 
                        updateUIProgress(ui, (chunkIndex/totalChunks)*100, `Retry ${retries}...`);
                    } else {
                        updateUIProgress(ui, 0, 'Failed');
                        ui.element.querySelector('.status-text').classList.add('status-error');
                        ui.element.querySelector('.status-text').classList.remove('status-uploading');
                    }
                }
            };

            // بدء الرفع
            uploadChunk();
        }

        // إنشاء الواجهة HTML لكل ملف
        function createFileUI(file, id) {
            const div = document.createElement('div');
            div.className = 'file-item';
            div.id = id;
            
            const ext = file.name.split('.').pop().toUpperCase();
            
            div.innerHTML = `
                <div class="file-icon">${ext.substring(0, 4)}</div>
                <div class="file-info">
                    <span class="file-name" title="${file.name}">${file.name}</span>
                    <span class="file-size">${formatSize(file.size)}</span>
                    <div class="progress-container">
                        <div class="progress-bar"></div>
                    </div>
                </div>
                <span class="status-text status-pending">Pending</span>
            `;
            
            fileList.prepend(div); // إضافة في الأعلى
            
            return {
                element: div,
                progressBar: div.querySelector('.progress-bar'),
                statusText: div.querySelector('.status-text')
            };
        }

        function updateUIProgress(ui, percent, text) {
            ui.progressBar.style.width = percent + '%';
            ui.statusText.textContent = text;
            if(percent < 100) {
                ui.statusText.classList.add('status-uploading');
            }
        }

    </script>
</body>
</html>