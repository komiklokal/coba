document.addEventListener('DOMContentLoaded', () => {
    const listEl = document.getElementById('historyList');
    const loadMoreBtn = document.getElementById('loadMore');
    const searchEl = document.getElementById('search');
    const sortEl = document.getElementById('sort');
    const dateStart = document.getElementById('dateStart');
    const dateEnd = document.getElementById('dateEnd');
    const clearBtn = document.getElementById('clearBtn');
    const statsEl = document.getElementById('stats');
    const filterToday = document.getElementById('filterToday');
    const filterWeek = document.getElementById('filterWeek');
    const filterMonth = document.getElementById('filterMonth');

    if (!listEl || !loadMoreBtn || !searchEl || !sortEl || !dateStart || !dateEnd || !clearBtn || !statsEl || !filterToday || !filterWeek || !filterMonth) {
        return;
    }

    let offset = 0;
    const limit = 12;
    function renderItem(item) {
        const resumeChapterId = item.resume_chapter_id || item.next_chapter_id || item.chapter_id;
        const div = document.createElement('div');
        div.className = 'history-item';
        div.innerHTML = `
            <div class="meta-row">
                <div class="title">${escapeHtml(item.komik_judul)}</div>
                <div class="when">${new Date(item.tanggal_baca).toLocaleString()}</div>
            </div>
            <div class="chapter">Chapter: ${escapeHtml(item.chapter_judul)}</div>
            <div class="actions">
                <a class="btn small" href="../chapter/chapter.php?id=${resumeChapterId}">Lanjutkan</a>
                <button class="btn danger small delete" data-id="${item.id}">Hapus</button>
            </div>
        `;
        div.querySelector('.delete').addEventListener('click', async () => {
            if (!confirm('Hapus item ini dari riwayat?')) return;
            const fd = new FormData(); fd.append('action', 'delete'); fd.append('id', item.id);
            const res = await fetch('riwayat_action.php', { method: 'POST', body: fd });
            const json = await res.json();
            if (json.success) { div.remove(); } else alert('Gagal menghapus');
        });
        return div;
    }
    function escapeHtml(s){return String(s).replace(/[&<>"']/g, c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":"&#39;"}[c]))}
    async function load(reset=false){
        if (reset){
            offset=0;
            listEl.innerHTML='';
            loadMoreBtn.style.display='';
        }
        const params = new URLSearchParams({ limit, offset, sort: sortEl.value, search: searchEl.value, dateStart: dateStart.value, dateEnd: dateEnd.value });
        const res = await fetch('riwayat_action.php?action=list&'+params.toString());
        const data = await res.json();
        if (data.items && data.items.length){
            data.items.forEach(it=>{ listEl.appendChild(renderItem(it)); });
            offset += data.items.length;
            loadMoreBtn.style.display = data.items.length >= limit ? '' : 'none';
        } else {
            if (offset===0) listEl.innerHTML = '<div class="no-history">Belum ada riwayat</div>';
            loadMoreBtn.style.display='none';
        }
        updateStats();
    }
    async function updateStats(){
        statsEl.textContent = 'Total item: ' + String(offset);
    }
    load(true);
    loadMoreBtn.addEventListener('click', ()=>load(false));
    [searchEl, sortEl, dateStart, dateEnd].forEach(el=>el.addEventListener('change', ()=>load(true)));
    filterToday.addEventListener('click', ()=>{
        const d = new Date(); dateStart.value = d.toISOString().slice(0,10); dateEnd.value = d.toISOString().slice(0,10); load(true);
    });
    filterWeek.addEventListener('click', ()=>{
        const now = new Date(); const start = new Date(now - 7*24*3600*1000); dateStart.value = start.toISOString().slice(0,10); dateEnd.value = new Date().toISOString().slice(0,10); load(true);
    });
    filterMonth.addEventListener('click', ()=>{
        const now = new Date(); const start = new Date(now.getFullYear(), now.getMonth(), 1); dateStart.value = start.toISOString().slice(0,10); dateEnd.value = new Date().toISOString().slice(0,10); load(true);
    });
    clearBtn.addEventListener('click', async ()=>{
        if (!confirm('Bersihkan semua riwayat baca?')) return;
        const fd = new FormData(); fd.append('action','clear');
        const res = await fetch('riwayat_action.php', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success){
            listEl.innerHTML='';
            offset = 0;
            loadMoreBtn.style.display='none';
            updateStats();
            alert('Riwayat dibersihkan');
        } else {
            alert('Gagal membersihkan');
        }
    });
});
