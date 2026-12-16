for (const input of document.querySelectorAll('input[name="photo"]')) {
    const form = input.form;
    const image = form.querySelector('img.material-photo');
    const remove = form.elements.remove_photo;
    let original = '', preview = '';
    function showPhoto() {
        if (preview) URL.revokeObjectURL(preview);
        const file = input.files[0];
        preview = file ? URL.createObjectURL(file) : '';
        const src = preview || (remove?.checked ? '' : original);
        image.hidden = !src;
        if (src) image.src = src;
        else image.removeAttribute('src');
    }
    input.addEventListener('change', () => {
        if (input.files[0]?.size > 2097152) {
            input.value = '';
            alert('กรุณาเลือกไฟล์ไม่เกิน 2 MB');
        }
        if (remove) {
            remove.checked = false;
            remove.parentElement.hidden = !!input.files.length || !original;
        }
        showPhoto();
    });
    remove?.addEventListener('change', showPhoto);
    form.closest('.modal').addEventListener('show.bs.modal', () => {
        input.value = '';
        if (remove) {
            original = input.dataset.original || '';
            remove.checked = false;
            remove.parentElement.hidden = !original;
        }
        showPhoto();
    });
}
