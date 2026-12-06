if (document.getElementsByClassName('input-image')[0])
    previewHandler('input-image', 'image');

if (document.getElementsByClassName('input-icon')[0])
    previewHandler('input-icon', 'icon');

if (document.getElementsByClassName('input-map')[0])
    previewHandler('input-map', 'map');

if (document.getElementsByClassName('input-plan')[0])
    previewHandler('input-plan', 'plan');

if (document.getElementsByClassName('input-surroundings')[0])
    previewHandler('input-surroundings', 'surroundings');

if (document.getElementsByClassName('input-exterior')[0])
    previewHandler('input-exterior', 'exterior');

if (document.getElementsByClassName('input-video')[0])
    previewHandler('input-video', 'video');

document.querySelectorAll('.preview-label').forEach(dropHandler);

function dropHandler(label) {
    var input_file = document.getElementById(label.htmlFor);
    if (!input_file) return;

    label.addEventListener('dragover', function (e) {
        e.preventDefault();
        label.classList.add('dragover');
    });

    label.addEventListener('dragleave', function (e) {
        if (!label.contains(e.relatedTarget)) label.classList.remove('dragover');
    });

    label.addEventListener('drop', function (e) {
        e.preventDefault();
        label.classList.remove('dragover');
        if (!e.dataTransfer.files.length) return;

        var dt = new DataTransfer();
        dt.items.add(e.dataTransfer.files[0]);
        input_file.files = dt.files;
        input_file.dispatchEvent(new Event('change'));
    });
}

function previewHandler(inputClassNameString, prefixName) {
    var input_file = document.getElementsByClassName(inputClassNameString)[0];
    input_file.addEventListener( "change",
        function () {
            if ($(this).val()) {

                var filename = $(this).val().split("\\");
                filename = filename[filename.length-1];
                $('#' + prefixName + '-filename').text(filename);

                if (prefixName == 'video') {
                    var media = URL.createObjectURL(this.files[0]);
                    var video = document.getElementById("video");
                    video.src = media;
                    video.style.display = "block";
                    video.controls = true;
                    video.play();
                } else
                    readURL(this, '#' + prefixName + '-preview');
            }
        }
    );
}

function readURL(input, imgPreviewIDnameString) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function (e) { $(imgPreviewIDnameString).attr('src', e.target.result); }
        reader.readAsDataURL(input.files[0]);
    }
}

document.querySelectorAll('input[type=file][data-preview]').forEach(function (input) {
    var preview = document.getElementById(input.dataset.preview);

    function show() {
        if (preview.src) URL.revokeObjectURL(preview.src);
        preview.hidden = !input.files.length;
        if (input.files.length) preview.src = URL.createObjectURL(input.files[0]);
    }

    input.addEventListener('change', show);
    if (input.form) input.form.addEventListener('reset', function () { setTimeout(show); });
});

document.querySelectorAll('input[type=file][data-preview-list]').forEach(function (input) {
    var list = document.getElementById(input.dataset.previewList);

    function show() {
        list.querySelectorAll('img').forEach(function (img) { URL.revokeObjectURL(img.src); });
        list.replaceChildren();
        list.hidden = !input.files.length;

        Array.from(input.files).forEach(function (file) {
            var item = document.createElement('div');
            item.className = 'col-3 mb-3 text-center';

            var img = document.createElement('img');
            img.className = 'img-fluid border-soft';
            img.src = URL.createObjectURL(file);
            img.alt = file.name;

            var name = document.createElement('small');
            name.className = 'd-block text-muted text-truncate';
            name.textContent = file.name;

            item.append(img, name);
            list.append(item);
        });
    }

    input.addEventListener('change', show);
    if (input.form) input.form.addEventListener('reset', function () { setTimeout(show); });
});

document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        if (!confirm(form.dataset.confirm)) event.preventDefault();
    });
});

document.querySelectorAll('[data-file-field]').forEach(function (field) {
    var input = field.querySelector('input[type=file]');
    var flag = field.querySelector('[data-file-remove-flag]');
    var newName = field.querySelector('[data-file-new]');
    var remove = field.querySelector('[data-file-remove]');
    var status = field.querySelector('[data-file-status]');
    var hasCurrent = field.classList.contains('has-current');

    function render() {
        var file = input.files[0];
        var removed = flag.value === '1';

        field.classList.toggle('is-new', !!file);
        field.classList.toggle('is-removed', removed);
        newName.textContent = file ? file.name : '';
        status.textContent = file
            ? field.dataset[hasCurrent ? 'statusReplace' : 'statusAdd']
            : removed ? field.dataset.statusRemove : '';
        remove.title = remove.dataset[file ? 'titleClear' : removed ? 'titleUndo' : 'titleRemove'];
        remove.setAttribute('aria-label', remove.title);
    }

    input.addEventListener('change', function () {
        flag.value = '0';
        render();
    });

    remove.addEventListener('click', function () {
        if (input.files.length) input.value = '';
        else flag.value = flag.value === '1' ? '0' : '1';
        render();
    });

    render();
});
