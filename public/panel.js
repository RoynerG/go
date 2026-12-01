(function () {
  'use strict';

  var app = document.querySelector('.app');
  var csrf = app ? app.dataset.csrf : '';

  /* ---------- Avisos (toasts) ---------- */
  function toast(type, message) {
    var stack = document.querySelector('[data-toasts]');
    if (!stack || !message) return;
    var item = document.createElement('div');
    item.className = 'toast ' + (type || 'info');
    item.setAttribute('role', type === 'error' ? 'alert' : 'status');
    var text = document.createElement('p');
    text.textContent = message;
    var close = document.createElement('button');
    close.type = 'button';
    close.setAttribute('aria-label', 'Cerrar aviso');
    close.textContent = '×';
    close.addEventListener('click', function () { item.remove(); });
    item.appendChild(text);
    item.appendChild(close);
    stack.appendChild(item);
    if (type !== 'error') setTimeout(function () { item.remove(); }, 6000);
  }

  // Un aviso puede sobrevivir a la recarga de la pagina.
  try {
    var pending = sessionStorage.getItem('pg-toast');
    if (pending) {
      sessionStorage.removeItem('pg-toast');
      var data = JSON.parse(pending);
      toast(data.type, data.message);
    }
  } catch (e) { /* sin sessionStorage */ }

  function reloadWith(type, message) {
    try { sessionStorage.setItem('pg-toast', JSON.stringify({ type: type, message: message })); } catch (e) { /* ignore */ }
    window.location.reload();
  }

  /* ---------- Peticiones ---------- */
  function post(url, body) {
    return fetch(url, {
      method: 'POST',
      body: body,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (response) {
      return response.json().catch(function () {
        return { ok: false, type: 'error', message: 'El servidor no respondio como se esperaba (HTTP ' + response.status + ').' };
      });
    });
  }

  function setBusy(button, busy) {
    if (!button) return;
    button.disabled = busy;
    button.classList.toggle('is-busy', busy);
  }

  /* ---------- Confirmacion ---------- */
  function confirmDialog(message) {
    return new Promise(function (resolve) {
      var dialog = document.createElement('dialog');
      dialog.className = 'dialog';
      dialog.innerHTML = '<form method="dialog"><h3>¿Confirmas esta accion?</h3><p class="muted"></p>' +
        '<div class="dialog-actions"><button class="btn btn-ghost" value="no">Cancelar</button>' +
        '<button class="btn btn-primary" value="yes">Confirmar</button></div></form>';
      dialog.querySelector('p').textContent = message;
      document.body.appendChild(dialog);
      dialog.addEventListener('close', function () {
        resolve(dialog.returnValue === 'yes');
        dialog.remove();
      });
      dialog.showModal();
      dialog.querySelector('[value=yes]').focus();
    });
  }

  /* ---------- Formularios AJAX (acciones de portal, cupos, disponibilidad) ---------- */
  document.addEventListener('submit', function (event) {
    var form = event.target.closest('form[data-ajax]');
    if (!form) return;
    event.preventDefault();
    var button = form.querySelector('[type=submit]');
    var ask = form.getAttribute('data-confirm');
    (ask ? confirmDialog(ask) : Promise.resolve(true)).then(function (ok) {
      if (!ok) return;
      setBusy(button, true);
      post(form.action, new FormData(form))
        .then(function (payload) {
          var type = payload.type || (payload.ok ? 'success' : 'error');
          if (payload.redirect) { window.location.href = payload.redirect; return; }
          if (payload.ok !== false && payload.reload !== false) { reloadWith(type, payload.message); return; }
          toast(type, payload.message || (payload.ok ? 'Listo.' : 'No se pudo completar la accion.'));
        })
        .catch(function () { toast('error', 'No hay conexion con el servidor. Intenta de nuevo.'); })
        .finally(function () {
          setBusy(button, false);
          var dialog = form.closest('dialog');
          if (dialog && dialog.open) dialog.close();
        });
    });
  });

  /* ---------- Navegacion, tema y menu ---------- */
  document.addEventListener('click', function (event) {
    var toggle = event.target.closest('[data-theme-toggle]');
    if (toggle) {
      var dark = document.documentElement.classList.toggle('theme-dark');
      try { localStorage.setItem('pg-theme', dark ? 'dark' : 'light'); } catch (e) { /* ignore */ }
      return;
    }
    if (event.target.closest('[data-menu-toggle]')) {
      app.classList.toggle('menu-open');
      return;
    }
    if (app && app.classList.contains('menu-open') && !event.target.closest('.sidebar')) {
      app.classList.remove('menu-open');
    }

    var opener = event.target.closest('[data-open-dialog]');
    if (opener) {
      var target = document.getElementById(opener.getAttribute('data-open-dialog'));
      if (target) target.showModal();
      return;
    }
    var closer = event.target.closest('[data-close-dialog]');
    if (closer) {
      closer.closest('dialog').close();
      return;
    }

    // Toda la fila del listado abre la ficha, salvo los botones y enlaces propios.
    var row = event.target.closest('tr[data-href]');
    if (row && !event.target.closest('a, button, form, input, select, label')) {
      window.location.href = row.getAttribute('data-href');
    }

    var menu = document.querySelector('.user-menu[open]');
    if (menu && !event.target.closest('.user-menu')) menu.removeAttribute('open');
  });

  // Filtros: los selects aplican al cambiar; la busqueda al pulsar Enter o tras una pausa.
  document.querySelectorAll('form[data-auto-submit]').forEach(function (form) {
    var timer = null;
    function submit() {
      var params = new URLSearchParams();
      new FormData(form).forEach(function (value, key) {
        if (String(value).trim() !== '') params.append(key, String(value).trim());
      });
      var action = form.getAttribute('action') || window.location.pathname;
      window.location.href = action + (params.toString() ? '?' + params.toString() : '');
    }
    form.addEventListener('change', function (event) {
      if (event.target.name === 'portal') {
        var state = form.querySelector('[name=estado_portal]');
        if (state) { state.value = ''; }
      }
      if (event.target.matches('select, input[type=checkbox]') || event.target.closest('.more-filters')) submit();
    });
    form.addEventListener('input', function (event) {
      if (event.target.type !== 'search') return;
      clearTimeout(timer);
      timer = setTimeout(submit, 700);
    });
    form.addEventListener('submit', function (event) { event.preventDefault(); submit(); });
  });

  /* ---------- Cupos de Mercado Libre ---------- */
  document.querySelectorAll('[data-ml-packs-card]').forEach(function (card) {
    var button = card.querySelector('[data-load-packs]');
    if (!button) return;
    button.addEventListener('click', function () {
      var body = new FormData();
      body.append('_token', csrf);
      setBusy(button, true);
      post(card.dataset.url, body).then(function (data) {
        var node = card.querySelector('[data-ml-packs-result]');
        if (!data.ok) { toast('error', data.message || 'No se pudieron consultar los cupos.'); return; }
        node.replaceChildren();
        if (!(data.packs || []).length) { node.textContent = 'La cuenta no tiene paquetes activos.'; return; }
        var names = { silver: 'Plata', gold: 'Oro', gold_premium: 'Oro Premium' };
        data.packs.forEach(function (pack) {
          var box = document.createElement('div');
          box.className = 'pack';
          var title = document.createElement('strong');
          title.textContent = pack.description || 'Paquete';
          var expires = document.createElement('small');
          expires.className = 'muted';
          expires.textContent = pack.date_expires ? 'Vence ' + new Date(pack.date_expires).toLocaleDateString('es-CO') : 'Sin vencimiento';
          var types = document.createElement('div');
          types.className = 'pack-types';
          (pack.listing_details || []).forEach(function (detail) {
            var badge = document.createElement('span');
            var left = Number(detail.remaining_listings || 0);
            badge.className = 'badge badge-' + (left > 0 ? 'success' : 'muted');
            badge.textContent = (names[detail.listing_type_id] || detail.listing_type_id) + ': ' + left + ' libres';
            types.appendChild(badge);
          });
          box.appendChild(title);
          box.appendChild(expires);
          box.appendChild(types);
          node.appendChild(box);
        });
      }).catch(function () {
        toast('error', 'No hay conexion con el servidor.');
      }).finally(function () { setBusy(button, false); });
    });
  });

  /* ---------- Usuarios ---------- */
  document.querySelectorAll('[data-edit-user]').forEach(function (button) {
    button.addEventListener('click', function () {
      var user = JSON.parse(button.getAttribute('data-edit-user'));
      var dialog = document.getElementById('user-dialog');
      var form = dialog.querySelector('form');
      form.action = window.location.pathname.replace(/\/$/, '') + '/' + user.id;
      form.elements.name.value = user.name;
      form.elements.email.value = user.email;
      form.elements.role.value = user.role;
      form.elements.active.checked = !!user.active;
      form.elements.password.value = '';
      dialog.showModal();
    });
  });
  document.querySelectorAll('[data-generate-password]').forEach(function (button) {
    button.addEventListener('click', function () {
      var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!#%+';
      var bytes = new Uint32Array(14);
      crypto.getRandomValues(bytes);
      var value = Array.prototype.map.call(bytes, function (n) { return chars[n % chars.length]; }).join('');
      button.parentElement.querySelector('[data-password]').value = value;
    });
  });

  /* ---------- Operaciones en vivo ---------- */
  var live = document.querySelector('[data-live-operations]');
  if (live) {
    var busy = false;
    var freshness = document.querySelector('[data-freshness]');
    setInterval(function () {
      if (busy || document.hidden) return;
      var results = document.querySelector('[data-activity-results]');
      if (results && results.contains(document.activeElement)) return;
      busy = true;
      fetch(live.dataset.url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
        .then(function (data) {
          if (!data.ok) throw new Error();
          var portals = (data.operation || {}).portals || {};
          Object.keys(portals).forEach(function (portal) {
            var queue = portals[portal].queue || {};
            live.querySelectorAll('[data-metric^="' + portal + ':"]').forEach(function (node) {
              var key = node.dataset.metric.split(':')[1];
              var value = queue[key];
              if (key === 'errors' && value == null) value = queue.failed;
              if (key !== 'last_synced_at') node.textContent = String(value || 0);
            });
          });
          if (results && typeof data.activity_html === 'string') results.innerHTML = data.activity_html;
          if (freshness) { freshness.textContent = 'Actualizado ' + new Date().toLocaleTimeString('es-CO'); freshness.classList.remove('is-stale'); }
        })
        .catch(function () { if (freshness) { freshness.textContent = 'Sin conexion · datos anteriores'; freshness.classList.add('is-stale'); } })
        .finally(function () { busy = false; });
    }, 15000);
  }

  /* ---------- Formulario de inmueble ---------- */
  var propertyForm = document.querySelector('[data-property-form]');
  if (propertyForm) initPropertyForm(propertyForm);

  function initPropertyForm(form) {
    var mediaUrl = form.dataset.mediaUrl;
    var contactUrl = form.dataset.contactUrl;
    var gallery = form.querySelector('[data-gallery]');
    var addTile = gallery.querySelector('.media-add');
    var dirty = false;

    form.addEventListener('input', function () { dirty = true; });
    window.addEventListener('beforeunload', function (event) {
      if (dirty) { event.preventDefault(); event.returnValue = ''; }
    });

    // Contadores de caracteres
    form.querySelectorAll('[data-counter]').forEach(function (field) {
      var counter = document.createElement('span');
      counter.className = 'counter';
      field.insertAdjacentElement('afterend', counter);
      function update() {
        var max = field.getAttribute('maxlength');
        counter.textContent = field.value.length + (max ? ' / ' + max : '') + ' caracteres';
      }
      field.addEventListener('input', update);
      update();
    });

    // Consultor visible solo si lo capto un consultor
    var captado = form.querySelector('[data-toggle-consultor]');
    var consultor = form.querySelector('[data-consultor-field]');
    if (captado && consultor) {
      captado.addEventListener('change', function () { consultor.hidden = captado.value !== 'Si'; });
    }

    // Nuevo propietario / consultor
    var contactDialog = document.getElementById('contact-dialog');
    var contactTarget = null;
    var contactType = null;
    form.querySelectorAll('[data-new-contact]').forEach(function (button) {
      button.addEventListener('click', function () {
        contactType = button.dataset.newContact;
        contactTarget = document.getElementById(button.dataset.target);
        contactDialog.querySelector('[data-contact-title]').textContent = contactType === 'propietarios' ? 'Nuevo propietario' : 'Nuevo consultor';
        contactDialog.querySelector('form').reset();
        contactDialog.showModal();
      });
    });
    if (contactDialog) {
      contactDialog.querySelector('form').addEventListener('submit', function (event) {
        event.preventDefault();
        var body = new FormData(event.target);
        body.append('_token', csrf);
        var button = event.target.querySelector('[type=submit]');
        setBusy(button, true);
        post(contactUrl + '/' + contactType, body).then(function (data) {
          if (!data.ok) { toast('error', data.message || 'No se pudo guardar.'); return; }
          var option = new Option(data.contact.nombre, data.contact.id, true, true);
          contactTarget.appendChild(option);
          contactTarget.dispatchEvent(new Event('change', { bubbles: true }));
          contactDialog.close();
          toast('success', 'Contacto creado en WordPress.');
        }).finally(function () { setBusy(button, false); });
      });
    }

    // Subida de fotos: cada foto se sube al elegirla y el formulario solo envia sus IDs.
    function uploadFile(file) {
      var body = new FormData();
      body.append('_token', csrf);
      body.append('file', file);
      return post(mediaUrl, body).then(function (data) {
        if (!data.ok) throw new Error(data.message || 'No se pudo subir ' + file.name);
        return data;
      });
    }
    function validImage(file) {
      if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { toast('error', '"' + file.name + '" no es JPG, PNG o WEBP.'); return false; }
      if (file.size > 3 * 1024 * 1024) { toast('error', '"' + file.name + '" pesa mas de 3 MB.'); return false; }
      return true;
    }
    function updateCount() {
      var count = gallery.querySelectorAll('[data-gallery-item]').length;
      form.querySelector('[data-gallery-count]').textContent = count + '/20';
      addTile.hidden = count >= 20;
    }
    var uploads = 0;
    function trackUpload(promise) {
      uploads++;
      return promise.finally(function () { uploads--; });
    }

    var portadaInput = form.querySelector('[data-upload=portada]');
    portadaInput.addEventListener('change', function () {
      var file = portadaInput.files[0];
      portadaInput.value = '';
      if (!file || !validImage(file)) return;
      var tile = form.querySelector('[data-portada-tile]');
      var img = tile.querySelector('img') || tile.insertBefore(document.createElement('img'), tile.firstChild);
      img.src = URL.createObjectURL(file);
      tile.classList.add('has-image', 'is-uploading');
      var pickLabel = tile.querySelector('.media-pick span');
      if (pickLabel) pickLabel.textContent = 'Cambiar';
      trackUpload(uploadFile(file)).then(function (data) {
        form.elements.portada_id.value = data.id;
        dirty = true;
      }).catch(function (error) {
        toast('error', error.message);
      }).finally(function () { tile.classList.remove('is-uploading'); });
    });

    var galleryInput = form.querySelector('[data-upload=galeria]');
    galleryInput.addEventListener('change', function () {
      var files = Array.prototype.slice.call(galleryInput.files);
      galleryInput.value = '';
      var free = 20 - gallery.querySelectorAll('[data-gallery-item]').length;
      if (files.length > free) toast('warning', 'Solo caben ' + free + ' fotos mas en la galeria.');
      files.slice(0, free).filter(validImage).reduce(function (chain, file) {
        var tile = document.createElement('figure');
        tile.className = 'media-tile has-image is-uploading';
        tile.setAttribute('data-gallery-item', '');
        tile.draggable = true;
        var img = document.createElement('img');
        img.src = URL.createObjectURL(file);
        img.alt = '';
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'tile-remove';
        remove.setAttribute('data-remove-image', '');
        remove.setAttribute('aria-label', 'Quitar foto');
        remove.textContent = '×';
        tile.appendChild(img);
        tile.appendChild(remove);
        gallery.insertBefore(tile, addTile);
        updateCount();
        // Una a la vez para no saturar el servidor.
        return chain.then(function () {
          return trackUpload(uploadFile(file)).then(function (data) {
            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'galeria_ids[]';
            hidden.value = data.id;
            tile.appendChild(hidden);
            dirty = true;
          }).catch(function (error) {
            toast('error', error.message);
            tile.remove();
            updateCount();
          }).finally(function () { tile.classList.remove('is-uploading'); });
        });
      }, Promise.resolve());
    });

    gallery.addEventListener('click', function (event) {
      var remove = event.target.closest('[data-remove-image]');
      if (!remove) return;
      remove.closest('[data-gallery-item]').remove();
      dirty = true;
      updateCount();
    });

    // Reordenar arrastrando
    var dragged = null;
    gallery.addEventListener('dragstart', function (event) {
      dragged = event.target.closest('[data-gallery-item]');
      if (dragged) dragged.classList.add('is-dragging');
    });
    gallery.addEventListener('dragend', function () {
      if (dragged) dragged.classList.remove('is-dragging');
      dragged = null;
    });
    gallery.addEventListener('dragover', function (event) {
      var over = event.target.closest('[data-gallery-item]');
      if (!dragged || !over || over === dragged) return;
      event.preventDefault();
      var rect = over.getBoundingClientRect();
      var after = event.clientX > rect.left + rect.width / 2;
      gallery.insertBefore(dragged, after ? over.nextSibling : over);
      dirty = true;
    });
    updateCount();

    // Guardar
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      form.querySelectorAll('.has-error').forEach(function (n) { n.classList.remove('has-error'); });
      if (uploads > 0) { toast('warning', 'Espera a que terminen de subir las fotos.'); return; }
      var invalid = Array.prototype.find.call(form.querySelectorAll('input, select, textarea'), function (field) {
        return !field.disabled && !field.checkValidity();
      });
      if (invalid) {
        var field = invalid.closest('.field');
        if (field) field.classList.add('has-error');
        invalid.focus();
        toast('error', 'Revisa el campo: ' + ((field && field.querySelector('span, label')) ? field.querySelector('span, label').textContent.replace('*', '').trim() : invalid.name));
        return;
      }
      if (!form.elements.portada_id.value) { toast('error', 'Agrega una foto de portada.'); return; }
      if (!form.elements.precio_venta.value && !form.elements.precio_arriendo.value) {
        form.elements.precio_venta.closest('.field').classList.add('has-error');
        toast('error', 'Escribe el precio de venta o el de arriendo.');
        return;
      }
      var button = form.querySelector('.form-footer [type=submit]');
      var status = form.querySelector('[data-form-status]');
      setBusy(button, true);
      if (status) status.textContent = 'Guardando en WordPress…';
      post(form.action, new FormData(form)).then(function (data) {
        if (data.ok && data.redirect) { dirty = false; window.location.href = data.redirect; return; }
        toast('error', data.message || 'No se pudo guardar.');
        if (status) status.textContent = 'Corrige el error y vuelve a guardar.';
      }).catch(function () {
        toast('error', 'No hay conexion con el servidor. Tus datos siguen en el formulario.');
      }).finally(function () { setBusy(button, false); });
    });
  }

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && app) app.classList.remove('menu-open');
  });
})();
