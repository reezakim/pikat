document.addEventListener('DOMContentLoaded', () => {
    const tombolCetak = document.querySelector('[data-tombol-cetak]');
    if (tombolCetak) {
        tombolCetak.addEventListener('click', () => {
            window.print();
        });
    }

    const pilihMulai = document.querySelector('[data-select-mulai]');
    const formMulai = document.querySelector('[data-form-mulai]');
    if (pilihMulai && formMulai) {
        pilihMulai.addEventListener('change', () => {
            formMulai.submit();
        });
    }
});
