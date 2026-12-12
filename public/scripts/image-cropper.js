(function () {
    function setup(cropperContainer) {
        const fileInput = document.getElementById(cropperContainer.dataset.imageCropper);
        const cropperImg = document.getElementById(cropperContainer.dataset.imageCropper + '-cropper-image');
        const cropperError = document.getElementById(cropperContainer.dataset.imageCropper + '-cropper-error');
        const form = fileInput ? fileInput.closest('form') : null;
        const targetW = Number(cropperContainer.dataset.width);
        const targetH = Number(cropperContainer.dataset.height);
        let cropper = null;

        if (!fileInput || !form) return;

        function closeCropper() {
            if (cropper) cropper.destroy();
            cropper = null;
            cropperContainer.style.display = 'none';
        }

        fileInput.addEventListener('change', function (e) {
            const file = e.target.files && e.target.files[0];
            closeCropper();
            cropperError.hidden = true;
            if (!file) return;
            if (!file.type.startsWith('image/')) {
                cropperError.hidden = false;
                return;
            }

            const reader = new FileReader();
            reader.onload = function (ev) {
                const probe = new Image();
                probe.onerror = function () {
                    cropperError.hidden = false;
                };
                probe.onload = function () {
                    cropperImg.src = ev.target.result;
                    cropperContainer.style.display = 'block';
                    cropper = new Cropper(cropperImg, {
                        aspectRatio: targetW / targetH,
                        viewMode: 0,
                        autoCropArea: 1,
                        background: false,
                        movable: true,
                        zoomable: true,
                        rotatable: false,
                        scalable: false,
                    });
                };
                probe.src = ev.target.result;
            };
            reader.readAsDataURL(file);
        });

        cropperImg.addEventListener('error', function () {
            if (!cropper) return;
            closeCropper();
            cropperError.hidden = false;
        });

        if (!form._pendingCrops) {
            form._pendingCrops = [];
            form.addEventListener('submit', function (e) {
                const active = form._pendingCrops.filter(function (c) { return c.hasCropper(); });
                if (active.length === 0) return;
                e.preventDefault();
                Promise.all(active.map(function (c) { return c.process(); })).then(function () {
                    form.submit();
                });
            });
        }

        form._pendingCrops.push({
            hasCropper: function () { return cropper !== null; },
            process: function () {
                return new Promise(function (resolve) {
                    if (!cropper) { resolve(); return; }
                    const originalFile = fileInput.files[0];
                    const canvas = cropper.getCroppedCanvas({
                        width: targetW,
                        height: targetH,
                        imageSmoothingQuality: 'high',
                    });
                    if (!canvas) { closeCropper(); resolve(); return; }
                    canvas.toBlob(function (blob) {
                        if (blob) {
                            const cropped = new File([blob], originalFile.name, { type: originalFile.type });
                            const dt = new DataTransfer();
                            dt.items.add(cropped);
                            fileInput.files = dt.files;
                        }
                        closeCropper();
                        resolve();
                    }, originalFile.type, 0.9);
                });
            },
        });
    }

    document.querySelectorAll('[data-image-cropper]').forEach(function (container) { setup(container); });
})();
