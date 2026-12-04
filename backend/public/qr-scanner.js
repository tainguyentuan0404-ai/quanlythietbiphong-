(function () {
    var activeStop = null;
    var detectorPromise = null;

    function resolveBarcodeDetector() {
        if (detectorPromise) {
            return detectorPromise;
        }
        if (typeof window.BarcodeDetector !== 'function') {
            detectorPromise = Promise.resolve(null);
            return detectorPromise;
        }
        if (typeof window.BarcodeDetector.getSupportedFormats === 'function') {
            detectorPromise = window.BarcodeDetector.getSupportedFormats()
                .then(function (formats) {
                    if (Array.isArray(formats) && formats.indexOf('qr_code') !== -1) {
                        return new window.BarcodeDetector({ formats: ['qr_code'] });
                    }
                    return null;
                })
                .catch(function () {
                    return null;
                });
            return detectorPromise;
        }
        try {
            detectorPromise = Promise.resolve(new window.BarcodeDetector({ formats: ['qr_code'] }));
        } catch (err) {
            detectorPromise = Promise.resolve(null);
        }
        return detectorPromise;
    }

    function decodeFrame(video, canvas, detector) {
        var width = video.videoWidth;
        var height = video.videoHeight;
        if (!width || !height) {
            return Promise.resolve('');
        }
        if (detector) {
            return detector.detect(video)
                .then(function (codes) {
                    if (Array.isArray(codes) && codes.length > 0 && codes[0].rawValue) {
                        return String(codes[0].rawValue).trim();
                    }
                    return '';
                })
                .catch(function () {
                    return decodeWithJsQr(video, canvas, width, height);
                });
        }
        return Promise.resolve(decodeWithJsQr(video, canvas, width, height));
    }

    function decodeWithJsQr(video, canvas, width, height) {
        if (typeof window.jsQR !== 'function') {
            return '';
        }
        var maxSide = 720;
        var scale = Math.min(1, maxSide / Math.max(width, height));
        var targetW = Math.max(1, Math.round(width * scale));
        var targetH = Math.max(1, Math.round(height * scale));
        if (canvas.width !== targetW || canvas.height !== targetH) {
            canvas.width = targetW;
            canvas.height = targetH;
        }
        var ctx = canvas.getContext('2d', { willReadFrequently: true });
        if (!ctx) {
            return '';
        }
        ctx.drawImage(video, 0, 0, targetW, targetH);
        var imageData = ctx.getImageData(0, 0, targetW, targetH);
        var result = window.jsQR(imageData.data, targetW, targetH, {
            inversionAttempts: 'dontInvert'
        });
        return result && result.data ? String(result.data).trim() : '';
    }

    function errorMessageFor(err) {
        var name = err && err.name ? String(err.name) : '';
        if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
            return 'Bạn đã từ chối quyền dùng camera. Hãy cấp quyền hoặc nhập mã thủ công vào ô bên trên.';
        }
        if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
            return 'Không tìm thấy camera trên thiết bị. Bạn có thể nhập mã thủ công vào ô bên trên.';
        }
        if (name === 'NotReadableError' || name === 'TrackStartError') {
            return 'Camera đang được ứng dụng khác sử dụng. Hãy đóng ứng dụng đó hoặc nhập mã thủ công.';
        }
        if (name === 'UnsupportedMediaDevices') {
            return 'Trình duyệt hiện không hỗ trợ mở camera (cần HTTPS hoặc localhost). Bạn vẫn có thể nhập mã thủ công.';
        }
        return 'Không thể mở camera để quét QR. Bạn vẫn có thể nhập mã thủ công vào ô bên trên.';
    }

    function openVideoStream() {
        var media = navigator.mediaDevices;
        if (!media || typeof media.getUserMedia !== 'function') {
            var unsupported = new Error('UnsupportedMediaDevices');
            unsupported.name = 'UnsupportedMediaDevices';
            return Promise.reject(unsupported);
        }
        return media.getUserMedia({
            video: { facingMode: { ideal: 'environment' } },
            audio: false
        }).catch(function (err) {
            var name = err && err.name ? String(err.name) : '';
            if (name === 'OverconstrainedError' || name === 'ConstraintNotSatisfiedError') {
                return media.getUserMedia({ video: true, audio: false });
            }
            throw err;
        });
    }

    function stopTracks(stream) {
        if (!stream || typeof stream.getTracks !== 'function') {
            return;
        }
        var tracks = stream.getTracks();
        for (var i = 0; i < tracks.length; i += 1) {
            tracks[i].stop();
        }
    }

    function setupScanner(container) {
        var form = container.querySelector('[data-qr-form]');
        var openButton = container.querySelector('[data-qr-open]');
        var box = container.querySelector('[data-qr-box]');
        var closeButton = container.querySelector('[data-qr-close]');
        var video = container.querySelector('[data-qr-video]');
        var canvas = container.querySelector('[data-qr-canvas]');
        var statusNode = container.querySelector('[data-qr-status]');
        var errorNode = container.querySelector('[data-qr-error]');
        var codeInput = form ? form.querySelector('input[name="code"]') : null;

        if (!form || !openButton || !box || !closeButton || !video || !canvas || !codeInput) {
            return;
        }

        var stream = null;
        var scanTimer = null;
        var isScanning = false;
        var isOpening = false;
        var hasSubmitted = false;

        function setError(message) {
            if (!errorNode) {
                return;
            }
            if (!message) {
                errorNode.textContent = '';
                errorNode.hidden = true;
                return;
            }
            errorNode.textContent = message;
            errorNode.hidden = false;
        }

        function setStatus(message) {
            if (statusNode) {
                statusNode.textContent = message || '';
            }
        }

        function stopScanner() {
            isOpening = false;
            isScanning = false;
            if (scanTimer !== null) {
                window.clearTimeout(scanTimer);
                scanTimer = null;
            }
            if (stream) {
                stopTracks(stream);
                stream = null;
            }
            if (video.srcObject) {
                stopTracks(video.srcObject);
                video.srcObject = null;
            }
            box.hidden = true;
            openButton.disabled = false;
            setStatus('');
            if (activeStop === stopScanner) {
                activeStop = null;
            }
        }

        function scheduleNextTick(detector) {
            if (!isScanning || hasSubmitted) {
                return;
            }
            scanTimer = window.setTimeout(function () {
                if (!isScanning || hasSubmitted) {
                    return;
                }
                decodeFrame(video, canvas, detector)
                    .then(function (decoded) {
                        if (!isScanning || hasSubmitted) {
                            return;
                        }
                        if (decoded) {
                            hasSubmitted = true;
                            stopScanner();
                            codeInput.value = decoded;
                            form.submit();
                            return;
                        }
                        scheduleNextTick(detector);
                    })
                    .catch(function () {
                        scheduleNextTick(detector);
                    });
            }, 120);
        }

        openButton.addEventListener('click', function () {
            if (isScanning || isOpening) {
                return;
            }
            if (activeStop) {
                activeStop();
            }
            setError('');
            hasSubmitted = false;
            isOpening = true;
            openButton.disabled = true;
            box.hidden = false;
            setStatus('Đang mở camera...');
            activeStop = stopScanner;

            Promise.all([openVideoStream(), resolveBarcodeDetector()])
                .then(function (results) {
                    var mediaStream = results[0];
                    var detector = results[1];
                    if (!isOpening) {
                        stopTracks(mediaStream);
                        return;
                    }
                    stream = mediaStream;
                    isOpening = false;
                    isScanning = true;
                    video.srcObject = mediaStream;
                    setStatus('Đưa mã QR thiết bị vào khung hình...');
                    return video.play()
                        .catch(function () {
                            return null;
                        })
                        .then(function () {
                            if (isScanning && !hasSubmitted) {
                                scheduleNextTick(detector);
                            }
                        });
                })
                .catch(function (err) {
                    stopScanner();
                    setError(errorMessageFor(err));
                    codeInput.focus();
                });
        });

        closeButton.addEventListener('click', function () {
            stopScanner();
            codeInput.focus();
        });
    }

    function focusRowById(rowId) {
        var row = document.getElementById(rowId);
        if (!row) {
            return;
        }
        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var qtyInput = row.querySelector('input[name="counted_quantity"]');
        if (qtyInput) {
            qtyInput.focus();
        }
    }

    function setupHighlightBehavior() {
        var pickButtons = document.querySelectorAll('[data-pick-item]');
        for (var i = 0; i < pickButtons.length; i += 1) {
            pickButtons[i].addEventListener('click', function (event) {
                var targetId = this.getAttribute('data-pick-item');
                if (targetId && document.getElementById(targetId)) {
                    event.preventDefault();
                    focusRowById(targetId);
                }
            });
        }
        if (pickButtons.length === 0) {
            var highlighted = document.querySelectorAll('tr.row-highlight');
            if (highlighted.length === 1 && highlighted[0].id) {
                focusRowById(highlighted[0].id);
            }
        }
    }

    function init() {
        var containers = document.querySelectorAll('section');
        for (var i = 0; i < containers.length; i += 1) {
            if (containers[i].querySelector('[data-qr-open]')) {
                setupScanner(containers[i]);
            }
        }
        setupHighlightBehavior();
        window.addEventListener('pagehide', function () {
            if (activeStop) {
                activeStop();
            }
        });
        window.addEventListener('beforeunload', function () {
            if (activeStop) {
                activeStop();
            }
        });
        document.addEventListener('visibilitychange', function () {
            if (document.hidden && activeStop) {
                activeStop();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
