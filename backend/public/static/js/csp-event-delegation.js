/**
 * SEC-02 — delegação de eventos (substitui onclick/onchange/onsubmit inline).
 *
 * data-csp-action / data-csp-click / data-csp-arg / data-csp-arg2 / data-csp-pass
 * data-csp-change / data-csp-confirm / data-csp-submit-check / data-csp-href / data-csp-click-id
 * data-csp-mousedown: barras de editor (age no mousedown e não tira a seleção do texto);
 *   ação pronta "formatar" + data-csp-arg="bold|italic|underline|..." roda o execCommand.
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

  /*
   * Diálogo único da plataforma (substitui confirm/alert/prompt nativos).
   * window.EducaDialogo.confirmar(texto, {titulo, ok, perigo}) -> Promise<boolean>
   * window.EducaDialogo.avisar(texto, {titulo, erro}) -> Promise<void>
   * window.EducaDialogo.pedirTexto(texto, {titulo, rotulo, ok, perigo, obrigatorio, minimo}) -> Promise<string|null>
   * Esc e clique fora cancelam.
   */
  var caixa = null;
  var pendente = null;

  function garantirCaixa() {
    if (caixa) return caixa;
    caixa = document.createElement('div');
    caixa.setAttribute('role', 'dialog');
    caixa.setAttribute('aria-modal', 'true');
    caixa.setAttribute('data-educa-dialogo', '');
    caixa.style.cssText = 'position:fixed;inset:0;z-index:90;display:none;align-items:center;justify-content:center;background:rgba(15,23,42,.45);padding:16px;';
    caixa.innerHTML = '<form data-csp-dialogo-form style="width:100%;max-width:30rem;background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.2);padding:20px;">'
      + '<h2 data-csp-dialogo-titulo style="display:none;margin:0 0 8px;font-size:16px;font-weight:600;color:#111827;"></h2>'
      + '<p data-csp-dialogo-texto style="margin:0 0 16px;color:#111827;font-size:14px;line-height:1.45;white-space:pre-line;"></p>'
      + '<label data-csp-dialogo-campo style="display:none;font-size:13px;color:#374151;margin-bottom:12px;"><span data-csp-dialogo-rotulo></span>'
      + '<textarea data-csp-dialogo-entrada rows="3" style="display:block;width:100%;margin-top:4px;border:1px solid #d1d5db;border-radius:8px;padding:8px;font-size:14px;"></textarea></label>'
      + '<p data-csp-dialogo-erro style="display:none;margin:0 0 10px;font-size:13px;color:#b91c1c;"></p>'
      + '<div style="display:flex;justify-content:flex-end;gap:8px;">'
      + '<button type="button" data-csp-dialogo-cancelar style="height:36px;padding:0 14px;border-radius:8px;border:1px solid #d1d5db;background:#fff;font-size:14px;">Cancelar</button>'
      + '<button type="submit" data-csp-dialogo-ok style="height:36px;padding:0 14px;border-radius:8px;border:0;background:#1d4ed8;color:#fff;font-size:14px;font-weight:600;">Confirmar</button>'
      + '</div></form>';
    document.body.appendChild(caixa);
    caixa.querySelector('[data-csp-dialogo-cancelar]').addEventListener('click', function () {
      encerrar(false);
    });
    caixa.querySelector('[data-csp-dialogo-form]').addEventListener('submit', function (ev) {
      ev.preventDefault();
      ev.stopPropagation();
      if (!pendente) return;
      if (pendente.comTexto) {
        var valor = caixa.querySelector('[data-csp-dialogo-entrada]').value.trim();
        var minimo = pendente.minimo || (pendente.obrigatorio ? 1 : 0);
        if (valor.length < minimo) {
          var erro = caixa.querySelector('[data-csp-dialogo-erro]');
          erro.textContent = minimo > 1 ? 'Escreva pelo menos ' + minimo + ' caracteres.' : 'Este campo é obrigatório.';
          erro.style.display = 'block';
          caixa.querySelector('[data-csp-dialogo-entrada]').focus();
          return;
        }
        encerrar(valor);
        return;
      }
      encerrar(true);
    });
    caixa.addEventListener('click', function (ev) {
      if (ev.target === caixa) encerrar(false);
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && caixa && caixa.style.display !== 'none' && pendente) {
        ev.preventDefault();
        ev.stopPropagation();
        encerrar(false);
      }
    }, true);
    return caixa;
  }

  function encerrar(resultado) {
    var atual = pendente;
    pendente = null;
    if (caixa) caixa.style.display = 'none';
    if (!atual) return;
    if (atual.comTexto) {
      atual.resolver(resultado === false ? null : resultado);
    } else if (atual.soAviso) {
      esquecerAviso();
      atual.resolver();
    } else {
      atual.resolver(resultado === true);
    }
  }

  function abrirDialogo(texto, op) {
    op = op || {};
    var el = garantirCaixa();
    if (pendente) encerrar(false);
    return new Promise(function (resolver) {
      pendente = {
        resolver: resolver,
        comTexto: !!op.comTexto,
        soAviso: !!op.soAviso,
        obrigatorio: op.obrigatorio !== false,
        minimo: op.minimo || 0
      };
      var titulo = el.querySelector('[data-csp-dialogo-titulo]');
      titulo.textContent = op.titulo || '';
      titulo.style.display = op.titulo ? 'block' : 'none';
      el.querySelector('[data-csp-dialogo-texto]').textContent = texto || (op.soAviso ? '' : 'Confirmar?');
      el.querySelector('[data-csp-dialogo-texto]').style.color = op.erro ? '#b91c1c' : '#111827';
      var campo = el.querySelector('[data-csp-dialogo-campo]');
      var entrada = el.querySelector('[data-csp-dialogo-entrada]');
      campo.style.display = op.comTexto ? 'block' : 'none';
      el.querySelector('[data-csp-dialogo-rotulo]').textContent = op.rotulo || '';
      entrada.value = op.valor || '';
      entrada.placeholder = op.placeholder || '';
      el.querySelector('[data-csp-dialogo-erro]').style.display = 'none';
      var cancelar = el.querySelector('[data-csp-dialogo-cancelar]');
      cancelar.style.display = op.soAviso ? 'none' : '';
      var ok = el.querySelector('[data-csp-dialogo-ok]');
      ok.textContent = op.ok || (op.soAviso ? 'OK' : 'Confirmar');
      ok.style.background = op.perigo ? '#b91c1c' : '#1d4ed8';
      el.style.display = 'flex';
      (op.comTexto ? entrada : ok).focus();
    });
  }

  window.EducaDialogo = {
    confirmar: function (texto, op) {
      return abrirDialogo(texto, op);
    },
    avisar: function (texto, op) {
      op = op || {};
      op.soAviso = true;
      // Muitas telas recarregam logo depois do aviso: ele fica guardado e reaparece na próxima página.
      guardarAviso(texto, op);
      return abrirDialogo(texto, op);
    },
    pedirTexto: function (texto, op) {
      op = op || {};
      op.comTexto = true;
      return abrirDialogo(texto, op);
    }
  };

  var CHAVE_AVISO = 'educaAvisoPendente';

  function guardarAviso(texto, op) {
    try {
      sessionStorage.setItem(CHAVE_AVISO, JSON.stringify({ texto: String(texto || ''), titulo: op.titulo || '', erro: !!op.erro, em: Date.now() }));
    } catch (e) { /* sem sessionStorage */ }
  }

  function esquecerAviso() {
    try { sessionStorage.removeItem(CHAVE_AVISO); } catch (e) { /* sem sessionStorage */ }
  }

  function mostrarAvisoGuardado() {
    var bruto = null;
    try { bruto = sessionStorage.getItem(CHAVE_AVISO); } catch (e) { return; }
    if (!bruto) return;
    esquecerAviso();
    var aviso = null;
    try { aviso = JSON.parse(bruto); } catch (e) { return; }
    if (!aviso || !aviso.texto || (Date.now() - (aviso.em || 0)) > 60000) return;
    window.EducaDialogo.avisar(aviso.texto, { titulo: aviso.titulo, erro: aviso.erro });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mostrarAvisoGuardado);
  } else {
    mostrarAvisoGuardado();
  }

  function pedirConfirmacao(mensagem, seguir) {
    abrirDialogo(mensagem).then(function (ok) {
      if (ok && typeof seguir === 'function') seguir();
    });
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

  window.EducaTudoCspActions.formatar = function (el, ev, comando) {
    if (comando) document.execCommand(comando, false, null);
  };

  document.addEventListener('mousedown', function (e) {
    var el = e.target && e.target.closest ? e.target.closest('[data-csp-mousedown]') : null;
    if (!el) return;
    e.preventDefault();
    callNamed(el.getAttribute('data-csp-mousedown'), el, e,
      el.getAttribute('data-csp-arg'), el.getAttribute('data-csp-arg2'), el.getAttribute('data-csp-pass'));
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
