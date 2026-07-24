document.addEventListener('DOMContentLoaded', () => {
	const options = Array.from(document.querySelectorAll('.lang-option'));
	const statusText = document.getElementById('statusText');
	const initial = (window.__INITIAL_LANG__ || localStorage.getItem('lang') || 'id').toLowerCase();

	function setActive(lang) {
		options.forEach(btn => btn.classList.toggle('active', btn.dataset.lang === lang));
	}

	setActive(initial);

	options.forEach(btn => {
		btn.addEventListener('click', async () => {
			const lang = (btn.dataset.lang || 'id').toLowerCase();
			localStorage.setItem('lang', lang);
			setActive(lang);

			try {
				const body = new URLSearchParams();
				body.set('lang', lang);
				const res = await fetch('bahasa_action.php', {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body
				});
				const json = await res.json();
				if (json && json.success) {
					statusText.textContent = lang === 'en' ? 'Saved.' : 'Tersimpan.';
				} else {
					statusText.textContent = lang === 'en' ? 'Failed to save.' : 'Gagal menyimpan.';
				}
			} catch (e) {
				statusText.textContent = lang === 'en' ? 'Failed to save.' : 'Gagal menyimpan.';
			}
		});
	});
});
