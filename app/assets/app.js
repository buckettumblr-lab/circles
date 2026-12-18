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

  // ระยะการมองเห็น: แถบเลื่อนผูกกับปุ่มเลือก (/circles 3 ขั้น, /orbit 5 ขั้น + สวิตช์ On Timeline)
  document.querySelectorAll('form.compose').forEach((f) => {
    const rangeBox = f.querySelector('[data-range]');
    const range = f.querySelector('[data-range-input]');
    const radios = [...f.querySelectorAll('input[name=visibility], input[name=level]')];
    const label = f.querySelector('[data-range-label]');
    const circBox = f.querySelector('[data-range-circles]');
    const boxes = [...f.querySelectorAll('input[name="circles[]"]')];
    const circleSteps = ((rangeBox && rangeBox.dataset.circleSteps) || '2').split(',');
    const tl = f.querySelector('input[name=ontimeline]');
    const tlWrap = f.querySelector('[data-timeline]');
    const tlHelp = f.querySelector('[data-timeline-help]');
    let tlManual = tl ? tl.checked : true;
    const max = range ? Number(range.max) : 3;
    const sync = () => {
      const r = radios.find((x) => x.checked) || radios[0];
      if (!r) return;
      const step = r.dataset.step;
      if (range) {
        range.value = step;
        range.style.setProperty('--p', ((step - 1) / (max - 1) * 100) + '%');
      }
      f.dataset.step = step;
      if (circBox) circBox.hidden = !circleSteps.includes(step);
      let desc = r.dataset.desc;
      if (circleSteps.includes(step)) {
        const n = boxes.filter((b) => b.checked).length;
        desc = n ? desc + ' · ' + n + ' วง' : 'ยังไม่ได้เลือกวง';
      }
      if (label) label.textContent = r.parentElement.textContent.trim() + ' · ' + desc;
      if (tl) {
        // Black Box เป็นคลังถาวร: บังคับเปิด On Timeline
        const isBox = r.name === 'level' && step === '2';
        if (isBox) { tl.checked = true; tl.disabled = true; } else if (tl.disabled) { tl.disabled = false; tl.checked = tlManual; }
        if (tlWrap) { tlWrap.classList.toggle('locked', isBox); tlWrap.classList.toggle('hole', !tl.checked); }
        if (tlHelp) tlHelp.textContent = isBox ? 'ล็อกไว้: Black Box เก็บถาวรเสมอ' : (tl.checked ? 'เปิด: โพสต์อยู่ถาวร' : 'ปิด: Black Hole หายเองใน 24 ชั่วโมง');
      }
    };
    if (range) range.addEventListener('input', () => { const r = radios.find((x) => x.dataset.step === range.value); if (r) r.checked = true; sync(); });
    radios.forEach((r) => r.addEventListener('change', sync));
    boxes.forEach((b) => b.addEventListener('change', sync));
    if (tl) tl.addEventListener('change', () => { tlManual = tl.checked; sync(); });
    // ฟอร์มส่งค่าช่องที่ปิดอยู่ไม่ได้: Black Box ส่ง ontimeline เองฝั่งเซิร์ฟเวอร์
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

{
  // ธีม Orbit: ดาวเคลื่อนเข้าหาจอช้า ๆ เหมือนกำลังเดินทางในอวกาศ
  // ปิดเองเมื่อผู้ใช้ตั้งค่าลดการเคลื่อนไหว และหยุดเมื่อสลับไปแท็บอื่น
  const body = document.body;
  const still = window.matchMedia('(prefers-reduced-motion: reduce)');
  if (body.classList.contains('orbit') && !still.matches) {
    const cv = document.createElement('canvas');
    cv.id = 'o-stars';
    cv.setAttribute('aria-hidden', 'true');
    body.prepend(cv);
    body.classList.add('has-stars');
    const ctx = cv.getContext('2d');
    const tints = ['255,255,255', '255,255,255', '255,255,255', '204,251,241', '45,212,191', '196,181,253'];
    let w = 0, h = 0, dpr = 1, stars = [];
    const make = (z) => ({ x: (Math.random() * 2 - 1), y: (Math.random() * 2 - 1), z: z ?? Math.random(), c: tints[(Math.random() * tints.length) | 0] });
    const resize = () => {
      dpr = Math.min(window.devicePixelRatio || 1, 2);
      w = window.innerWidth; h = window.innerHeight;
      cv.width = w * dpr; cv.height = h * dpr;
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      const n = Math.round(Math.min(320, (w * h) / 4500));
      while (stars.length < n) stars.push(make());
      stars.length = n;
    };
    resize();
    window.addEventListener('resize', resize);
    const SPEED = 0.0000143; // ยิ่งน้อยยิ่งช้า: ดาวหนึ่งดวงใช้ราว 69 วินาทีจากไกลสุดถึงขอบจอ
    let last = performance.now(), raf = 0;
    const frame = (now) => {
      const dt = Math.min(now - last, 50);
      last = now;
      ctx.clearRect(0, 0, w, h);
      const cx = w / 2, cy = h / 2, f = Math.max(w, h) * 0.5;
      for (const s of stars) {
        const pz = s.z;
        s.z -= dt * SPEED;
        if (s.z <= 0.02) { Object.assign(s, make(1)); continue; }
        const x = cx + (s.x / s.z) * f, y = cy + (s.y / s.z) * f;
        if (x < -20 || x > w + 20 || y < -20 || y > h + 20) { Object.assign(s, make(1)); continue; }
        const px = cx + (s.x / pz) * f, py = cy + (s.y / pz) * f;
        const near = 1 - s.z;
        const a = Math.min(1, 0.28 + near * 0.8);
        const r = 0.5 + near * 1.7;
        ctx.strokeStyle = 'rgba(' + s.c + ',' + (a * 0.5).toFixed(3) + ')';
        ctx.lineWidth = r;
        ctx.beginPath(); ctx.moveTo(px, py); ctx.lineTo(x, y); ctx.stroke();
        ctx.fillStyle = 'rgba(' + s.c + ',' + a.toFixed(3) + ')';
        ctx.beginPath(); ctx.arc(x, y, r, 0, 6.2832); ctx.fill();
      }
      raf = requestAnimationFrame(frame);
    };
    const start = () => { if (!raf) { last = performance.now(); raf = requestAnimationFrame(frame); } };
    const stop = () => { cancelAnimationFrame(raf); raf = 0; };
    document.addEventListener('visibilitychange', () => (document.hidden ? stop() : start()));
    still.addEventListener('change', (e) => { if (e.matches) { stop(); cv.remove(); body.classList.remove('has-stars'); } });
    start();
  }
}

{
  // เลือกไฟล์แล้วส่งฟอร์มทันที (รูปโปรไฟล์, ภาพปก)
  document.addEventListener('change', (e) => {
    const i = e.target.closest('input[type=file][data-autosubmit]');
    if (i && i.files.length && i.form) i.form.submit();
  });

  // แชร์โปรไฟล์: เปิดกล่อง QR + ลิงก์
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-share]');
    if (!b) return;
    const d = document.getElementById('share-dlg');
    if (!d) return;
    const box = d.querySelector('[data-qr]');
    if (box && !box.dataset.done && typeof qrcode === 'function') {
      const q = qrcode(0, 'M');
      q.addData(b.dataset.share);
      q.make();
      box.innerHTML = q.createSvgTag({ cellSize: 5, margin: 3, scalable: true });
      box.dataset.done = '1';
    }
    d.showModal();
  });
}

{
  // Black Hole: นับถอยหลังและลดแถบเวลาทุก 30 วินาที หมดเวลาแล้วซ่อนโพสต์
  const tick = () => {
    const now = Date.now();
    document.querySelectorAll('.post[data-expires]').forEach((p) => {
      const exp = Number(p.dataset.expires), made = Number(p.dataset.created);
      const left = Math.max(0, exp - now);
      const t = p.querySelector('[data-decay-text]');
      if (t) { const h = Math.floor(left / 3600000), m = Math.floor((left % 3600000) / 60000); t.textContent = h + ' ชม. ' + String(m).padStart(2, '0') + ' นาที'; }
      const fill = p.querySelector('.decay-fill');
      if (fill && exp > made) fill.style.width = Math.max(3, Math.min(100, left / (exp - made) * 100)) + '%';
      if (left <= 0) p.classList.add('gone');
    });
  };
  if (document.querySelector('.post[data-expires]')) { tick(); setInterval(tick, 30000); }
}
