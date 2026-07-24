document.addEventListener('DOMContentLoaded', function() {
    const filterHeaders = document.querySelectorAll('.filter-header');
    filterHeaders.forEach(header => {
        header.addEventListener('click', function() {
            const toggleType = this.getAttribute('data-toggle');
            const optionsDiv = document.getElementById(toggleType + 'Options');
            if (optionsDiv) {
                if (optionsDiv.style.display === 'none' || optionsDiv.style.display === '') {
                    optionsDiv.style.display = 'block';
                    this.classList.add('active');
                    const chevron = this.querySelector('.fa-chevron-down');
                    if (chevron) {
                        chevron.style.transform = 'rotate(180deg)';
                    }
                } else {
                    optionsDiv.style.display = 'none';
                    this.classList.remove('active');
                    const chevron = this.querySelector('.fa-chevron-down');
                    if (chevron) {
                        chevron.style.transform = 'rotate(0deg)';
                    }
                }
            }
        });
    });
    const genreCheckboxes = document.querySelectorAll('input[name="genre[]"]');
    const allGenreCheckbox = genreCheckboxes[0]; 
    if (allGenreCheckbox) {
        allGenreCheckbox.addEventListener('change', function() {
            if (this.checked) {
                genreCheckboxes.forEach((cb, index) => {
                    if (index > 0) cb.checked = false;
                });
            }
        });
        genreCheckboxes.forEach((cb, index) => {
            if (index > 0) {
                cb.addEventListener('change', function() {
                    if (this.checked) {
                        allGenreCheckbox.checked = false;
                    }
                    const anyChecked = Array.from(genreCheckboxes).slice(1).some(c => c.checked);
                    if (!anyChecked) {
                        allGenreCheckbox.checked = true;
                    }
                });
            }
        });
    }
});
