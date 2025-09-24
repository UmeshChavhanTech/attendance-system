<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance System</title>
    <script src="https://cdn.jsdelivr.net/npm/@tensorflow/tfjs"></script>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background: #f5f5f5; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 10px; }
        .camera-container { position: relative; margin: 20px 0; }
        #video { width: 100%; max-width: 640px; border: 2px solid #ddd; border-radius: 5px; }
        #canvas { display: none; }
        .btn { padding: 10px 20px; margin: 5px; border: none; border-radius: 5px; cursor: pointer; }
        .btn-primary { background: #007bff; color: white; }
        .btn-success { background: #28a745; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        .btn:disabled { background: #6c757d; cursor: not-allowed; }
        .status { padding: 10px; margin: 10px 0; border-radius: 5px; }
        .status-clocked-in { background: #d4edda; color: #155724; }
        .status-absent { background: #f8d7da; color: #721c24; }
        .status-completed { background: #d1ecf1; color: #0c5460; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Attendance System</h1>
        <p>Welcome, {{ auth()->user()->name }}!</p>

        <div id="statusContainer" class="status"></div>

        <div class="camera-container">
            <video id="video" autoplay playsinline></video>
            <canvas id="canvas"></canvas>
        </div>

        <button id="captureBtn" class="btn btn-primary" onclick="capturePhoto()">Capture Photo</button>
        <button id="clockInBtn" class="btn btn-success" onclick="clockIn()" disabled>Clock In</button>
        <button id="clockOutBtn" class="btn btn-danger" onclick="clockOut()" disabled>Clock Out</button>

        <div id="message"></div>

        <hr>
        <h3>Attendance History</h3>
        <div id="history"></div>
    </div>

    <script>
        let currentNonce = null;
        let currentPhotoBlob = null;
        let stream = null;

        // Initialize camera
        async function initCamera() {
            try {
                stream = await navigator.mediaDevices.getUserMedia({ 
                    video: { 
                        width: { ideal: 1280 },
                        height: { ideal: 720 },
                        facingMode: 'user' 
                    } 
                });
                document.getElementById('video').srcObject = stream;
            } catch (err) {
                document.getElementById('message').innerHTML = 
                    '<div style="color: red;">Error accessing camera: ' + err.message + '</div>';
            }
        }

        // Get nonce from server
        async function getNonce() {
            try {
                const response = await fetch('/attendance/nonce', {
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                });
                const data = await response.json();
                currentNonce = data.nonce;
                return true;
            } catch (err) {
                showMessage('Error getting security token: ' + err.message, 'error');
                return false;
            }
        }

        // Capture photo from camera
        async function capturePhoto() {
            if (!stream) {
                showMessage('Camera not available', 'error');
                return;
            }

            const video = document.getElementById('video');
            const canvas = document.getElementById('canvas');
            const context = canvas.getContext('2d');

            // Set canvas size to match video
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;

            // Draw current video frame to canvas
            context.drawImage(video, 0, 0, canvas.width, canvas.height);

            // Get nonce before capturing
            if (!await getNonce()) {
                return;
            }

            // Convert to blob
            canvas.toBlob(async (blob) => {
                currentPhotoBlob = blob;
                
                // Enable appropriate buttons
                const status = await getAttendanceStatus();
                document.getElementById('clockInBtn').disabled = status.canClockIn ? false : true;
                document.getElementById('clockOutBtn').disabled = status.canClockOut ? false : true;
                
                showMessage('Photo captured successfully! You can now clock in/out.', 'success');
            }, 'image/jpeg', 0.85);
        }

        // Clock in
        async function clockIn() {
            await performAttendanceAction('/attendance/clock-in', 'Clock In');
        }

        // Clock out
        async function clockOut() {
            await performAttendanceAction('/attendance/clock-out', 'Clock Out');
        }

        // Common function for attendance actions
        async function performAttendanceAction(url, action) {
            if (!currentPhotoBlob || !currentNonce) {
                showMessage('Please capture a photo first', 'error');
                return;
            }

            const formData = new FormData();
            formData.append('nonce', currentNonce);
            formData.append('photo', currentPhotoBlob, 'attendance.jpg');
            formData.append('captured_at', new Date().toISOString());

            // Add geolocation if available
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(position => {
                    formData.append('latitude', position.coords.latitude);
                    formData.append('longitude', position.coords.longitude);
                    sendAttendanceRequest(url, formData, action);
                }, () => {
                    sendAttendanceRequest(url, formData, action);
                });
            } else {
                sendAttendanceRequest(url, formData, action);
            }
        }

        async function sendAttendanceRequest(url, formData, action) {
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: formData
                });

                const data = await response.json();

                if (response.ok) {
                    showMessage(action + ' successful!', 'success');
                    currentPhotoBlob = null;
                    updateStatus();
                    loadHistory();
                } else {
                    showMessage(data.message || action + ' failed', 'error');
                }
            } catch (err) {
                showMessage('Network error: ' + err.message, 'error');
            }
        }

        // Get current attendance status
        async function getAttendanceStatus() {
            try {
                const response = await fetch('/attendance/status');
                const data = await response.json();
                return data.attendance ? {
                    canClockIn: !data.attendance.clock_in_at,
                    canClockOut: data.attendance.clock_in_at && !data.attendance.clock_out_at
                } : { canClockIn: true, canClockOut: false };
            } catch (err) {
                return { canClockIn: true, canClockOut: false };
            }
        }

        // Update status display
        async function updateStatus() {
            try {
                const response = await fetch('/attendance/status');
                const data = await response.json();
                const container = document.getElementById('statusContainer');
                
                if (data.attendance) {
                    let statusText = '';
                    let statusClass = '';
                    
                    if (data.attendance.clock_in_at && data.attendance.clock_out_at) {
                        statusText = `Completed - In: ${new Date(data.attendance.clock_in_at).toLocaleTimeString()}, Out: ${new Date(data.attendance.clock_out_at).toLocaleTimeString()}`;
                        statusClass = 'status-completed';
                    } else if (data.attendance.clock_in_at) {
                        statusText = `Clocked In at ${new Date(data.attendance.clock_in_at).toLocaleTimeString()}`;
                        statusClass = 'status-clocked-in';
                    } else {
                        statusText = 'Not clocked in today';
                        statusClass = 'status-absent';
                    }
                    
                    container.innerHTML = `<div class="${statusClass}">${statusText}</div>`;
                }
            } catch (err) {
                console.error('Error updating status:', err);
            }
        }

        // Load attendance history
        async function loadHistory() {
            try {
                const response = await fetch('/attendance/history');
                const data = await response.json();
                const historyContainer = document.getElementById('history');
                
                let html = '<table style="width: 100%; border-collapse: collapse;">';
                html += '<tr><th style="border: 1px solid #ddd; padding: 8px;">Date</th><th style="border: 1px solid #ddd; padding: 8px;">Clock In</th><th style="border: 1px solid #ddd; padding: 8px;">Clock Out</th><th style="border: 1px solid #ddd; padding: 8px;">Duration</th></tr>';
                
                data.data.forEach(log => {
                    html += `<tr>
                        <td style="border: 1px solid #ddd; padding: 8px;">${log.work_date}</td>
                        <td style="border: 1px solid #ddd; padding: 8px;">${log.clock_in_at ? new Date(log.clock_in_at).toLocaleTimeString() : 'N/A'}</td>
                        <td style="border: 1px solid #ddd; padding: 8px;">${log.clock_out_at ? new Date(log.clock_out_at).toLocaleTimeString() : 'N/A'}</td>
                        <td style="border: 1px solid #ddd; padding: 8px;">${log.duration || 'N/A'}</td>
                    </tr>`;
                });
                
                html += '</table>';
                historyContainer.innerHTML = html;
            } catch (err) {
                console.error('Error loading history:', err);
            }
        }

        function showMessage(message, type) {
            const messageDiv = document.getElementById('message');
            messageDiv.innerHTML = `<div style="color: ${type === 'error' ? 'red' : 'green'}; margin: 10px 0;">${message}</div>`;
            setTimeout(() => messageDiv.innerHTML = '', 5000);
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', async function() {
            await initCamera();
            await updateStatus();
            await loadHistory();
        });
    </script>
</body>
</html>