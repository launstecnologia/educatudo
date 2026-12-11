/**
 * SEC-02 — delegação de eventos (substitui onclick/onchange/onsubmit inline).
 *
 * data-csp-action / data-csp-click / data-csp-arg / data-csp-arg2 / data-csp-pass
 * data-csp-change / data-csp-confirm / data-csp-submit-check / data-csp-href / data-csp-click-id
 */
(function () {
  window.EducaTudoCspActions = window.EducaTudoCspActions || {};

  function callNamed(name, el, ev, arg, arg2, pass) {
    if (typeof window.EducaTudoCspActions[name] === 'function') {
      window.EducaTudoCspActions[name](el, ev, arg, arg2);
      return true;
    }
    if (typeof window[name] !== 'function') {
      return false;
    }
    if (pass === 'el') {
      window[name](el);
      return true;
    }
    if (pass === 'value') {
      window[name](el && el.value);
      return true;
    }
    if (pass === 'event') {
      window[name](ev);
      return true;
    }
    if (arg !== null && arg !== undefined && arg !== '' && arg2 !== null && arg2 !== undefined && arg2 !== '') {
      var a1 = arg;
      var a2 = arg2;
      if (arg === 'true' || arg === 'false') a1 = arg === 'true';
      if (arg2 === 'true' || arg2 === 'false') a2 = arg2 === 'true';
      window[name](a1, a2);
      return true;
    }
    if (arg !== null && arg !== undefined && arg !== '') {
      var a = arg;
      if (arg === 'true' || arg === 'false') a = arg === 'true';
      window[name](a);
      return true;
    }
    window[name]();
    return true;
  }

  window.EducaTudoCspActions['encerrar-matricula'] = function (el) {
    var formId = el.getAttribute('data-form');
    var form = formId ? document.getElementById(formId) : null;
    if (!form) return;
    var entrada = el.getAttribute('data-entrada') || '';
    var fim = el.getAttribute('data-fim') || '';
    abrirEncerrarMatricula(form, {
      entrada: entrada,
      fim: fim,
      sugerida: el.getAttribute('data-sugerida') || ''
    });
  };

  var caixaEncerrar = null;

  function abrirEncerrarMatricula(form, limites) {
    if (!caixaEncerrar) {
      caixaEncerrar = document.createElement('div');
      caixaEncerrar.setAttribute('role', 'dialog');
      caixaEncerrar.setAttribute('aria-modal', 'true');
      caixaEncerrar.style.cssText = 'position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;background:rgba(15,23,42,.45);padding:16px;';
      caixaEncerrar.innerHTML = '<form data-csp-encerrar-form style="width:100%;max-width:28rem;background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.2);padding:20px;">'
        + '<h2 style="margin:0 0 8px;font-size:16px;color:#111827;">Encerrar matrícula</h2>'
        + '<p style="margin:0 0 12px;font-size:13px;color:#4b5563;">A saída fica entre a data de entrada e o fim do ano letivo.</p>'
        + '<label style="display:block;font-size:13px;color:#374151;margin-bottom:10px;">Data de saída'
        + '<input data-csp-encerrar-data type="date" required style="display:block;width:100%;height:36px;margin-top:4px;border:1px solid #d1d5db;border-radius:8px;padding:0 8px;"></label>'
        + '<label data-csp-encerrar-tipo-rotulo style="display:none;font-size:13px;color:#374151;margin-bottom:10px;">Motivo da saída'
        + '<select data-csp-encerrar-tipo style="display:block;width:100%;height:36px;margin-top:4px;border:1px solid #d1d5db;border-radius:8px;padding:0 8px;background:#fff;"></select></label>'
        + '<label style="display:block;font-size:13px;color:#374151;margin-bottom:8px;">Observação'
        + '<textarea data-csp-encerrar-motivo required rows="3" style="display:block;width:100%;margin-top:4px;border:1px solid #d1d5db;border-radius:8px;padding:8px;"></textarea></label>'
        + '<p data-csp-encerrar-erro style="display:none;margin:0 0 10px;font-size:13px;color:#b91c1c;"></p>'
        + '<div style="display:flex;justify-content:flex-end;gap:8px;">'
        + '<button type="button" data-csp-encerrar-cancelar style="height:36px;padding:0 14px;border-radius:8px;border:1px solid #d1d5db;background:#fff;">Cancelar</button>'
        + '<button type="submit" style="height:36px;padding:0 14px;border-radius:8px;border:0;background:#b91c1c;color:#fff;font-weight:600;">Encerrar</button>'
        + '</div></form>';
      document.body.appendChild(caixaEncerrar);
      caixaEncerrar.querySelector('[data-csp-encerrar-cancelar]').addEventListener('click', function () {
        caixaEncerrar.style.display = 'none';
      });
      caixaEncerrar.addEventListener('click', function (ev) {
        if (ev.target === caixaEncerrar) caixaEncerrar.style.display = 'none';
      });
    }
    var dialogForm = caixaEncerrar.querySelector('[data-csp-encerrar-form]');
    var data = caixaEncerrar.querySelector('[data-csp-encerrar-data]');
    var motivo = caixaEncerrar.querySelector('[data-csp-encerrar-motivo]');
    var erro = caixaEncerrar.querySelector('[data-csp-encerrar-erro]');
    data.min = limites.entrada || '';
    data.max = limites.fim || '';
    data.value = limites.sugerida || '';
    motivo.value = '';
    erro.style.display = 'none';
    var opcoesTipo = form.querySelector('[data-csp-encerrar-opcoes]');
    var tipo = caixaEncerrar.querySelector('[data-csp-encerrar-tipo]');
    var tipoRotulo = caixaEncerrar.querySelector('[data-csp-encerrar-tipo-rotulo]');
    tipo.innerHTML = opcoesTipo ? opcoesTipo.innerHTML : '';
    tipo.value = '';
    tipoRotulo.style.display = opcoesTipo ? 'block' : 'none';
    var entradaInvalida = !!(limites.entrada && limites.fim && limites.entrada > limites.fim);
    data.disabled = entradaInvalida;
    motivo.disabled = entradaInvalida;
    var btnEncerrar = dialogForm.querySelector('button[type="submit"]');
    if (btnEncerrar) btnEncerrar.disabled = entradaInvalida;
    if (entradaInvalida) {
      erro.textContent = 'Corrija a data de entrada primeiro.';
      erro.style.display = 'block';
    }
    dialogForm.onsubmit = function (ev) {
      ev.preventDefault();
      if (entradaInvalida) {
        erro.textContent = 'Corrija a data de entrada primeiro.';
        erro.style.display = 'block';
        return;
      }
      var saida = data.value;
      var texto = (motivo.value || '').trim();
      if (!saida || !texto || (opcoesTipo && !tipo.value)) {
        erro.textContent = 'Informe a data de saída, o motivo da saída e a observação.';
        erro.style.display = 'block';
        return;
      }
      if (!limites.fim) {
        erro.textContent = 'O ano letivo desta matrícula não tem data de fim.';
        erro.style.display = 'block';
        return;
      }
      if ((limites.entrada && saida < limites.entrada) || (limites.fim && saida > limites.fim)) {
        erro.textContent = 'A data de saída deve ficar entre a entrada e o fim do ano letivo.';
        erro.style.display = 'block';
        return;
      }
      var campoData = form.querySelector('[name="data_saida"]');
      var campoMotivo = form.querySelector('[name="motivo"]');
      if (campoData) campoData.value = saida;
      if (campoMotivo) campoMotivo.value = texto;
      if (opcoesTipo) opcoesTipo.value = tipo.value;
      caixaEncerrar.style.display = 'none';
      if (typeof form.requestSubmit === 'function') form.requestSubmit();
      else form.submit();
    };
    caixaEncerrar.style.display = 'flex';
    data.focus();
  }

  window.EducaTudoCspActions['toggle-menu-group'] = function (el) {
    var group = el.getAttribute('data-csp-group');
    if (group && typeof window.toggleMenuGroup === 'function') {
      window.toggleMenuGroup(group);
    }
  };

  window.EducaTudoCspActions['__cspSubmitClosestForm'] = function (el) {
    var form = el && el.closest ? el.closest('form') : null;
    if (form) form.submit();
  };

  var caixa = null;
  var aoConfirmar = null;

  function garantirCaixa() {
    if (caixa) return caixa;
    caixa = document.createElement('div');
    caixa.setAttribute('role', 'dialog');
    caixa.setAttribute('aria-modal', 'true');
    caixa.style.cssText = 'position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;background:rgba(15,23,42,.45);padding:16px;';
    caixa.innerHTML = '<div style="width:100%;max-width:28rem;background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.2);padding:20px;">'
      + '<p data-csp-dialogo-texto style="margin:0 0 16px;color:#111827;font-size:14px;line-height:1.45;"></p>'
      + '<div style="display:flex;justify-content:flex-end;gap:8px;">'
      + '<button type="button" data-csp-dialogo-cancelar style="height:36px;padding:0 14px;border-radius:8px;border:1px solid #d1d5db;background:#fff;font-size:14px;">Cancelar</button>'
      + '<button type="button" data-csp-dialogo-ok style="height:36px;padding:0 14px;border-radius:8px;border:0;background:#1d4ed8;color:#fff;font-size:14px;font-weight:600;">Confirmar</button>'
      + '</div></div>';
    document.body.appendChild(caixa);
    caixa.querySelector('[data-csp-dialogo-cancelar]').addEventListener('click', function () {
      fecharCaixa();
    });
    caixa.querySelector('[data-csp-dialogo-ok]').addEventListener('click', function () {
      var seguir = aoConfirmar;
      fecharCaixa();
      if (typeof seguir === 'function') seguir();
    });
    caixa.addEventListener('click', function (ev) {
      if (ev.target === caixa) fecharCaixa();
    });
    return caixa;
  }

  function fecharCaixa() {
    aoConfirmar = null;
    if (caixa) caixa.style.display = 'none';
  }

  function pedirConfirmacao(mensagem, seguir) {
    var el = garantirCaixa();
    el.querySelector('[data-csp-dialogo-texto]').textContent = mensagem || 'Confirmar?';
    aoConfirmar = seguir;
    el.style.display = 'flex';
    var ok = el.querySelector('[data-csp-dialogo-ok]');
    if (ok) ok.focus();
  }

  function confirmacaoJaAceita(el) {
    return el && el.getAttribute('data-csp-confirmed') === '1';
  }

  function serializarFormulario(form) {
    if (!form) return null;
    var fd = new FormData(form);
    var pares = [];
    fd.forEach(function (value, name) {
      pares.push({ name: name, value: value });
    });
    return {
      action: form.getAttribute('action') || '',
      method: (form.getAttribute('method') || 'get').toLowerCase(),
      pares: pares
    };
  }

  function submeterFormularioConfirmado(snapshot, formRef, submitter) {
    if (formRef && document.body.contains(formRef)) {
      formRef.setAttribute('data-csp-confirmed', '1');
      if (typeof formRef.requestSubmit === 'function') {
        if (submitter && document.body.contains(submitter)) {
          formRef.requestSubmit(submitter);
        } else {
          formRef.requestSubmit();
        }
      } else {
        formRef.submit();
      }
      return;
    }
    if (!snapshot || !snapshot.action) return;
    var temp = document.createElement('form');
    temp.method = snapshot.method === 'get' ? 'get' : 'post';
    temp.action = snapshot.action;
    temp.style.display = 'none';
    snapshot.pares.forEach(function (par) {
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = par.name;
      input.value = par.value;
      temp.appendChild(input);
    });
    document.body.appendChild(temp);
    temp.submit();
  }

  document.addEventListener('click', function (e) {
    var el = e.target && e.target.closest
      ? e.target.closest('[data-csp-action],[data-csp-click],[data-csp-confirm],[data-csp-href],[data-csp-click-id]')
      : null;
    if (!el) return;

    if (el.hasAttribute('data-csp-confirm') && !el.hasAttribute('data-csp-submit-check')) {
      if (confirmacaoJaAceita(el)) {
        el.removeAttribute('data-csp-confirmed');
      } else {
        var msg = el.getAttribute('data-csp-confirm') || 'Confirmar?';
        e.preventDefault();
        e.stopPropagation();
        // data-csp-confirm pode estar no FORM: el.form seria undefined.
        var formRefBtn = el.tagName === 'FORM'
          ? el
          : (el.form || (el.closest ? el.closest('form') : null));
        var snapshotBtn = formRefBtn ? serializarFormulario(formRefBtn) : null;
        pedirConfirmacao(msg, function () {
          // Sempre preferir snapshot: o dropdown de ações some do DOM ao abrir o diálogo.
          if (snapshotBtn && snapshotBtn.action) {
            submeterFormularioConfirmado(snapshotBtn, null, null);
            return;
          }
          if (formRefBtn && document.body.contains(formRefBtn)) {
            submeterFormularioConfirmado(null, formRefBtn, null);
            return;
          }
          el.setAttribute('data-csp-confirmed', '1');
          el.click();
        });
        return;
      }
      if (!el.hasAttribute('data-csp-click') && !el.hasAttribute('data-csp-action') && !el.hasAttribute('data-csp-href')) {
        return;
      }
    }

    if (el.hasAttribute('data-csp-href')) {
      e.preventDefault();
      window.location.href = el.getAttribute('data-csp-href');
      return;
    }

    if (el.hasAttribute('data-csp-click-id')) {
      e.preventDefault();
      var target = document.getElementById(el.getAttribute('data-csp-click-id'));
      if (target) target.click();
      return;
    }

    if (el.hasAttribute('data-csp-action')) {
      var action = el.getAttribute('data-csp-action');
      if (action && typeof window.EducaTudoCspActions[action] === 'function') {
        e.preventDefault();
        window.EducaTudoCspActions[action](el, e);
        return;
      }
    }

    if (el.hasAttribute('data-csp-click')) {
      var fn = el.getAttribute('data-csp-click');
      var arg = el.getAttribute('data-csp-arg');
      var arg2 = el.getAttribute('data-csp-arg2');
      var pass = el.getAttribute('data-csp-pass');
      if (fn && callNamed(fn, el, e, arg, arg2, pass)) {
        e.preventDefault();
        e.stopPropagation();
      } else if (fn && typeof console !== 'undefined' && console.warn) {
        console.warn('[CSP] handler ausente:', fn);
      }
    }
  });

  document.addEventListener('change', function (e) {
    var el = e.target;
    if (!el || !el.getAttribute) return;
    var fn = el.getAttribute('data-csp-change');
    if (!fn) return;
    var arg = el.getAttribute('data-csp-arg');
    var pass = el.getAttribute('data-csp-pass') || 'value';
    callNamed(fn, el, e, arg, null, pass);
  });

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || !form.getAttribute) return;

    if (form.hasAttribute('data-csp-confirm')) {
      if (confirmacaoJaAceita(form)) {
        form.removeAttribute('data-csp-confirmed');
      } else {
        var cmsg = form.getAttribute('data-csp-confirm') || 'Confirmar?';
        e.preventDefault();
        e.stopPropagation();
        var snapshotForm = serializarFormulario(form);
        pedirConfirmacao(cmsg, function () {
          // Snapshot primeiro: menu/dropdown pode ter removido o form do DOM.
          if (snapshotForm && snapshotForm.action) {
            submeterFormularioConfirmado(snapshotForm, null, null);
            return;
          }
          submeterFormularioConfirmado(snapshotForm, form, null);
        });
        return;
      }
    }

    if (form.hasAttribute('data-csp-submit-check')) {
      var check = form.getAttribute('data-csp-submit-check');
      if (check && typeof window[check] === 'function') {
        var ok = window[check]();
        if (ok === false) {
          e.preventDefault();
        }
      }
    }

    if (form.hasAttribute('data-csp-submit-pass-el')) {
      var fnEl = form.getAttribute('data-csp-submit-pass-el');
      if (fnEl && typeof window[fnEl] === 'function') {
        var okEl = window[fnEl](form);
        if (okEl === false) {
          e.preventDefault();
        }
      }
    }
  }, true);
})();
