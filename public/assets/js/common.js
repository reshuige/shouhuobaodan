const Api = {
  normalizeUrl(url) {
    if (typeof url !== 'string') {
      return url;
    }
    if (url.startsWith('/api/index.php/')) {
      const route = url.slice('/api/index.php/'.length).replace(/^\/+/, '');
      return '/api/index.php?r=' + encodeURIComponent(route);
    }
    if (url.startsWith('/api/') && !url.startsWith('/api/index.php')) {
      const route = url.slice('/api/'.length).replace(/^\/+/, '');
      return '/api/index.php?r=' + encodeURIComponent(route);
    }
    return url;
  },
  request(url, method = 'GET', data = null, options = {}) {
    const headers = Object.assign({
      'X-Requested-With': 'XMLHttpRequest'
    }, options.headers || {});
    let body;
    const normalizedUrl = this.normalizeUrl(url);

    if (data instanceof FormData) {
      body = data;
    } else if (data && method !== 'GET') {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(data);
    }

    let finalUrl = normalizedUrl;
    if (method === 'GET' && data && typeof data === 'object') {
      const q = new URLSearchParams(data).toString();
      finalUrl += (normalizedUrl.includes('?') ? '&' : '?') + q;
    }

    return fetch(finalUrl, {
      method,
      headers,
      body,
      credentials: 'same-origin'
    }).then(async (res) => {
      const text = await res.text();
      let payload = null;

      if (text) {
        try {
          payload = JSON.parse(text);
        } catch (error) {
          payload = {
            code: res.ok ? 500 : res.status,
            msg: '接口返回异常，请检查 Nginx/PHP 配置',
            data: {
              status: res.status,
              body: text.slice(0, 300)
            }
          };
        }
      }

      if (!payload) {
        payload = {
          code: res.ok ? 0 : res.status,
          msg: res.ok ? 'ok' : ('请求失败（HTTP ' + res.status + '）'),
          data: null
        };
      }

      if (!res.ok && (!payload.code || payload.code === 0)) {
        payload.code = res.status || 500;
      }

      return payload;
    }).catch((error) => ({
      code: 500,
      msg: '网络请求失败：' + (error && error.message ? error.message : '未知错误'),
      data: null
    }));
  },
  get(url, params = null) {
    return this.request(url, 'GET', params);
  },
  post(url, data = null) {
    return this.request(url, 'POST', data);
  }
};

function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function formToObject(form) {
  const data = {};
  const formData = new FormData(form);
  formData.forEach((value, key) => {
    if (Object.prototype.hasOwnProperty.call(data, key)) {
      if (!Array.isArray(data[key])) {
        data[key] = [data[key]];
      }
      data[key].push(value);
      return;
    }
    data[key] = value;
  });
  return data;
}

function notify(message) {
  const text = String(message || '');
  const toast = document.createElement('div');
  toast.className = 'app-toast';
  toast.textContent = text;
  toast.style.cssText = 'position:fixed;left:50%;top:24px;transform:translateX(-50%);background:rgba(0,0,0,.78);color:#fff;padding:10px 16px;border-radius:999px;z-index:100000;font-size:14px;box-shadow:0 8px 20px rgba(0,0,0,.18);';
  document.body.appendChild(toast);
  setTimeout(() => {
    toast.remove();
  }, 2000);
}

const Modal = (() => {
  let seed = 1;
  const pool = {};

  function close(id) {
    const item = pool[id];
    if (!item) {
      return;
    }
    item.remove();
    delete pool[id];
  }

  function get(id) {
    return pool[id] || null;
  }

  function open(options = {}) {
    const id = seed++;
    const width = Array.isArray(options.area) ? options.area[0] : '640px';
    const height = Array.isArray(options.area) ? options.area[1] : '';
    const maxWidth = /^(\d+)(px)?$/.test(width) ? width : '92vw';
    const maxHeight = typeof height === 'string' && height ? height : '86vh';
    const wrapper = document.createElement('div');
    wrapper.className = 'layui-layer-shim';
    wrapper.dataset.layerId = String(id);
    wrapper.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.35);z-index:99999;display:flex;align-items:center;justify-content:center;padding:24px 16px;overflow:auto;';
    wrapper.innerHTML = `
      <div class="layui-layer" style="width:min(${maxWidth}, 92vw);max-height:min(${maxHeight}, 86vh);background:#fff;border-radius:14px;box-shadow:0 18px 48px rgba(0,0,0,.2);overflow:hidden;display:flex;flex-direction:column;">
        <div class="layui-layer-title" style="padding:14px 18px;font-size:18px;font-weight:700;border-bottom:1px solid #eee;display:flex;justify-content:space-between;align-items:center;">
          <span>${escapeHtml(options.title || '提示')}</span>
          <button type="button" class="app-modal-close" style="border:none;background:none;font-size:20px;cursor:pointer;color:#999;">&times;</button>
        </div>
        <div class="layui-layer-content" style="padding:0;overflow:auto;flex:1;">${options.content || ''}</div>
        ${Array.isArray(options.btn) && options.btn.length ? `
        <div class="layui-layer-btn" style="padding:14px 18px;border-top:1px solid #eee;display:flex;gap:10px;justify-content:flex-end;">
          ${options.btn.map((label, index) => `<button type="button" class="app-modal-btn" data-index="${index}" style="border:none;border-radius:8px;padding:10px 16px;cursor:pointer;${index === 0 ? 'background:#b31b1b;color:#fff;' : 'background:#f1f1f1;color:#333;'}">${escapeHtml(label)}</button>`).join('')}
        </div>` : ''}
      </div>
    `;
    document.body.appendChild(wrapper);
    pool[id] = wrapper;

    wrapper.querySelector('.app-modal-close').addEventListener('click', () => close(id));
    wrapper.addEventListener('click', (event) => {
      if (event.target === wrapper && options.shadeClose !== false) {
        close(id);
      }
    });

    wrapper.querySelectorAll('.app-modal-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        const idx = Number(btn.dataset.index || 0);
        if (idx === 0 && typeof options.yes === 'function') {
          options.yes(id);
          return;
        }
        close(id);
      });
    });

    if (typeof options.success === 'function') {
      options.success(wrapper, id);
    }

    return id;
  }

  return { open, close, get };
})();

window.layer = window.layer || {
  msg(message) {
    notify(message);
    return 0;
  },
  open(options) {
    return Modal.open(options);
  },
  close(index) {
    Modal.close(index);
  },
  confirm(message, yes) {
    if (window.confirm(message) && typeof yes === 'function') {
      yes(0);
    }
  },
  prompt(options, yes) {
    const text = window.prompt(options && options.title ? options.title : '请输入内容', '');
    if (text !== null && typeof yes === 'function') {
      yes(text, 0);
    }
  }
};

function authJump(isAdmin = false) {
  const target = isAdmin ? '/admin/login.php' : '/h5/login.php';
  window.location.href = target;
}

function handleApiRes(res, success, fail) {
  if (res.code === 0) {
    success && success(res.data, res.msg);
    return;
  }
  if (res.code === 401) {
    fail ? fail(res) : window.layer.msg(res.msg || '请重新登录');
    return;
  }
  window.layer.msg(res.msg || '请求失败');
  fail && fail(res);
}

window.AppUI = {
  escapeHtml,
  formToObject,
  notify,
  modal: Modal
};
