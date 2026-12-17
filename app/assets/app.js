{
  // คลิกข้อความสำเร็จรูป แล้วเติมลงช่องพิมพ์
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-fill]');
    if (!b) return;
    const t = document.querySelector(b.dataset.fill);
    if (!t) return;
    const text = b.dataset.text || '';
    t.value = ('replace' in b.dataset || !t.value.trim()) ? text : t.value.trim() + ' ' + text;
    t.focus();
  });

  // Enter = ส่ง, Shift+Enter = ขึ้นบรรทัดใหม่
  document.querySelectorAll('[data-enter-submit]').forEach((t) => {
    t.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && t.value.trim()) {
        e.preventDefault();
        t.form.requestSubmit();
      }
    });
  });

  // แชต: เลื่อนลงล่างสุด และดึงข้อความใหม่ทุก 8 วินาที
  const th = document.getElementById('thread');
  if (th) {
    th.scrollTop = th.scrollHeight;
    const src = th.dataset.poll;
    let last = th.innerHTML;
    const tick = async () => {
      if (document.hidden) return;
      try {
        const r = await fetch(src, { credentials: 'same-origin', cache: 'no-store' });
        if (!r.ok) return;
        const html = await r.text();
        if (html !== last) {
          const atBottom = th.scrollHeight - th.scrollTop - th.clientHeight < 80;
          th.innerHTML = html;
          last = html;
          if (atBottom) th.scrollTop = th.scrollHeight;
        }
      } catch (err) { /* ลองใหม่รอบถัดไป */ }
    };
    setInterval(tick, 8000);
    document.addEventListener('visibilitychange', tick);
  }

  // ดูตัวอย่างรูปโปรไฟล์ก่อนบันทึก
  document.querySelectorAll('input[type=file][data-preview]').forEach((inp) => {
    inp.addEventListener('change', () => {
      const f = inp.files && inp.files[0];
      const box = document.querySelector(inp.dataset.preview);
      if (!f || !box) return;
      const img = document.createElement('img');
      img.className = 'av';
      img.width = 96; img.height = 96; img.alt = '';
      img.src = URL.createObjectURL(f);
      box.replaceChildren(img);
    });
  });

  // แจ้งปัญหา: หัวข้อสำเร็จรูปตามประเภทที่เลือก
  const presets = document.getElementById('subject-presets');
  if (presets) {
    const subject = document.getElementById('subject');
    const render = () => {
      const r = document.querySelector('input[name=category]:checked');
      const list = r ? JSON.parse(r.dataset.presets || '[]') : [];
      presets.replaceChildren(...list.map((t) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'chip';
        b.textContent = t;
        b.addEventListener('click', () => { subject.value = t; document.getElementById('body').focus(); });
        return b;
      }));
    };
    document.querySelectorAll('input[name=category]').forEach((r) => r.addEventListener('change', render));
    render();
  }
}

{
  // ปุ่มคัดลอก
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-copy]');
    if (!b) return;
    const el = document.querySelector(b.dataset.copy);
    if (!el) return;
    try { await navigator.clipboard.writeText(el.value || el.textContent); } catch (err) { el.select && el.select(); document.execCommand && document.execCommand('copy'); }
    const t = b.textContent; b.textContent = 'คัดลอกแล้ว'; setTimeout(() => { b.textContent = t; }, 1500);
  });
}

{
  // กล่องสร้างโพสต์ (dialog): เปิดจากปุ่มโพสต์ ปิดได้ด้วยปุ่ม ×, Esc หรือคลิกนอกกล่อง
  document.addEventListener('click', (e) => {
    const o = e.target.closest('[data-open]');
    if (o) {
      const d = document.querySelector(o.dataset.open);
      if (d && typeof d.showModal === 'function') {
        e.preventDefault();
        d.showModal();
        const t = d.querySelector('textarea');
        if (t) t.focus();
      }
      return;
    }
    const c = e.target.closest('[data-close]');
    if (c) { const d = c.closest('dialog'); if (d) d.close(); return; }
    if (e.target.tagName === 'DIALOG') {
      const r = e.target.getBoundingClientRect();
      const inside = e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
      if (!inside) e.target.close();
    }
  });

  // ถามก่อนลบ
  document.addEventListener('submit', (e) => {
    const f = e.target.closest('form[data-confirm]');
    if (f && !confirm(f.dataset.confirm)) e.preventDefault();
  }, true);

  // ระยะการมองเห็น: แถบเลื่อน 3 ขั้น ผูกกับปุ่มเลือก (เฉพาะฉัน / วงที่เลือก / สาธารณะ)
  document.querySelectorAll('form.compose').forEach((f) => {
    const range = f.querySelector('[data-range-input]');
    const radios = [...f.querySelectorAll('input[name=visibility]')];
    const label = f.querySelector('[data-range-label]');
    const circBox = f.querySelector('[data-range-circles]');
    const boxes = [...f.querySelectorAll('input[name="circles[]"]')];
    const sync = () => {
      const r = radios.find((x) => x.checked) || radios[0];
      if (!r) return;
      const step = r.dataset.step;
      if (range) {
        range.value = step;
        range.style.setProperty('--p', ((step - 1) / 2 * 100) + '%');
      }
      f.dataset.step = step;
      if (circBox) circBox.hidden = step !== '2';
      let desc = r.dataset.desc;
      if (step === '2') {
        const n = boxes.filter((b) => b.checked).length;
        desc = n ? 'เห็นเฉพาะ ' + n + ' วงที่เลือก' : 'ยังไม่ได้เลือกวง: เห็นเฉพาะคุณ';
      }
      if (label) label.textContent = r.parentElement.textContent.trim() + ' · ' + desc;
    };
    if (range) range.addEventListener('input', () => { const r = radios.find((x) => x.dataset.step === range.value); if (r) r.checked = true; sync(); });
    radios.forEach((r) => r.addEventListener('change', sync));
    boxes.forEach((b) => b.addEventListener('change', sync));
    sync();

    // นับตัวอักษร
    const ta0 = f.querySelector('textarea');
    const counter = ta0 && document.querySelector('[data-count-for="' + ta0.id + '"]');
    if (counter) ta0.addEventListener('input', () => { counter.textContent = ta0.value.length + ' / 5000'; });

    // ตัวอย่างรูปก่อนโพสต์
    const inp = f.querySelector('[data-thumbs-for]');
    const box = f.querySelector('[data-thumbs]');
    if (inp && box) {
      inp.addEventListener('change', () => {
        const files = [...inp.files].slice(0, 4);
        box.replaceChildren(...files.map((file) => { const i = document.createElement('img'); i.alt = ''; i.src = URL.createObjectURL(file); return i; }));
        if (inp.files.length > 4) { const s = document.createElement('span'); s.className = 'muted small'; s.textContent = 'ใส่ได้ 4 รูป'; box.append(s); }
      });
    }

    // ช่องพิมพ์ขยายตามข้อความ
    const ta = f.querySelector('textarea');
    if (ta) ta.addEventListener('input', () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 360) + 'px'; });
  });

  // ถูกใจโดยไม่โหลดหน้าใหม่
  document.addEventListener('submit', async (e) => {
    const f = e.target.closest('form[data-like]');
    if (!f || e.defaultPrevented) return;
    e.preventDefault();
    const btn = f.querySelector('button');
    btn.disabled = true;
    try {
      const r = await fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
      if (!r.ok) throw new Error('like');
      const j = await r.json();
      btn.classList.toggle('on', j.liked);
      btn.setAttribute('aria-pressed', j.liked ? 'true' : 'false');
      btn.querySelector('span').textContent = j.count || '';
    } catch (err) { f.submit(); }
    btn.disabled = false;
  });
}
