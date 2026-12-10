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
