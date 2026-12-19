/* F-Droid Store Web — 渐进增强脚本：搜索建议（自动补全）、复制按钮、防重复提交。 */
(function () {
  'use strict';
  var body = document.body;
  var base = body.dataset.base || '';
  var repoUrl = body.dataset.repo || '';
  var i18n = {};
  try { i18n = JSON.parse(body.dataset.strings || '{}'); } catch (e) { i18n = {}; }
  var lang = body.dataset.locale || 'en';

  function api(path, params) {
    var qs = new URLSearchParams(params);
    qs.set('lang', lang);
    return fetch(base + path + '?' + qs.toString(), { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .catch(function () { return null; });
  }

  function mediaUrl(remote, label) {
    return base + '/media?src=' + encodeURIComponent(remote) + '&fallback=1&label=' + encodeURIComponent(label || '?');
  }

  // ---- 搜索建议 ----
  var input = document.querySelector('input[data-suggest]');
  var list = document.getElementById('suggest-list');
  var timer = null;
  var seq = 0;
  var active = -1;
  var items = [];

  function hideList() {
    if (!list) return;
    list.hidden = true;
    list.innerHTML = '';
    input.setAttribute('aria-expanded', 'false');
    active = -1;
    items = [];
  }

  function renderList() {
    list.innerHTML = '';
    if (!items.length) {
      var empty = document.createElement('div');
      empty.className = 'suggest-empty';
      empty.textContent = i18n.noResults || 'No results';
      list.appendChild(empty);
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      return;
    }
    items.forEach(function (it, idx) {
      var a = document.createElement('a');
      a.className = 'suggest-item';
      a.setAttribute('role', 'option');
      a.href = base + '/repo/app?' + new URLSearchParams({ url: repoUrl, id: it.id }).toString();
      var img = document.createElement('img');
      img.alt = '';
      img.width = 32; img.height = 32;
      img.src = it.icon ? mediaUrl(it.icon, it.name) : base + '/assets/img/app-placeholder.svg';
      var text = document.createElement('span');
      var name = document.createElement('span');
      name.className = 's-name'; name.textContent = it.name;
      var id = document.createElement('span');
      id.className = 's-id'; id.textContent = ' · ' + it.id;
      text.appendChild(name); text.appendChild(id);
      a.appendChild(img); a.appendChild(text);
      a.addEventListener('mouseenter', function () { setActive(idx); });
      list.appendChild(a);
    });
    list.hidden = false;
    input.setAttribute('aria-expanded', 'true');
    setActive(-1);
  }

  function setActive(idx) {
    active = idx;
    if (!list) return;
    Array.prototype.forEach.call(list.querySelectorAll('.suggest-item'), function (el, i) {
      el.setAttribute('aria-selected', i === idx ? 'true' : 'false');
    });
  }

  function suggest(q) {
    if (!input || !list) return;
    if (!q || q.length < 2 || !repoUrl) { hideList(); return; }
    var mySeq = ++seq;
    api('/api/search', { url: repoUrl, q: q, limit: 8 }).then(function (data) {
      if (mySeq !== seq) return;
      items = (data && data.items) || [];
      renderList();
    });
  }

  if (input && list) {
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var v = input.value.trim();
      timer = setTimeout(function () { suggest(v); }, 180);
    });
    input.addEventListener('keydown', function (ev) {
      if (list.hidden) return;
      if (ev.key === 'ArrowDown') {
        ev.preventDefault();
        setActive(Math.min(items.length - 1, active + 1));
      } else if (ev.key === 'ArrowUp') {
        ev.preventDefault();
        setActive(Math.max(0, active - 1));
      } else if (ev.key === 'Enter') {
        if (active >= 0 && list.querySelectorAll('.suggest-item')[active]) {
          ev.preventDefault();
          list.querySelectorAll('.suggest-item')[active].click();
        } else {
          hideList();
        }
      } else if (ev.key === 'Escape') {
        hideList();
      }
    });
    document.addEventListener('click', function (ev) {
      if (!list.hidden && !list.contains(ev.target) && ev.target !== input) hideList();
    });
  }

  // ---- 复制按钮 ----
  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest ? ev.target.closest('[data-copy]') : null;
    if (!btn) return;
    var text = btn.getAttribute('data-copy');
    if (!text) return;
    var done = function () {
      btn.classList.add('copied');
      var old = btn.getAttribute('title') || '';
      btn.setAttribute('title', i18n.copied || 'Copied');
      setTimeout(function () { btn.classList.remove('copied'); if (old) btn.setAttribute('title', old); }, 1200);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { fallbackCopy(text); done(); });
    } else if (fallbackCopy(text)) {
      done();
    }
  });

  function fallbackCopy(text) {
    try {
      var ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select();
      var ok = document.execCommand('copy');
      document.body.removeChild(ta);
      return ok;
    } catch (e) { return false; }
  }

  // ---- 语言切换表单：切换时保留 query，不在不相关页面丢了状态 ----
  var langForm = document.querySelector('[data-lang-form]');
  if (langForm) {
    langForm.addEventListener('submit', function () {
      // 切换语言时去掉 page 参数，避免切换后页码错位（保留其他）
      var pageField = langForm.querySelector('input[name="page"]');
      if (pageField) pageField.remove();
    });
  }

  // ---- 防重复提交 ----
  Array.prototype.forEach.call(document.querySelectorAll('[data-repo-form]'), function (form) {
    form.addEventListener('submit', function () {
      var btn = form.querySelector('button[type="submit"]');
      if (btn) { btn.disabled = true; btn.textContent = i18n.loading || 'Loading…'; }
    });
  });

  // 首页 URL 输入：自动去掉末尾斜杠并允许无协议输入
  var repoInput = document.getElementById('repo-url');
  if (repoInput) {
    repoInput.addEventListener('blur', function () {
      var v = repoInput.value.trim();
      if (v && !/^[a-z][a-z0-9+.-]*:\/\//i.test(v)) v = 'https://' + v;
      repoInput.value = v.replace(/\/+$/, '');
    });
  }
})();
