const { createHmac, timingSafeEqual } = require('node:crypto');

function assinaturaValida(dados, assinatura, segredo) {
  if (!segredo || segredo.length < 32 || !/^[a-f0-9]{64}$/.test(assinatura || '')) return false;
  const esperado = createHmac('sha256', segredo).update(dados).digest();
  return timingSafeEqual(esperado, Buffer.from(assinatura, 'hex'));
}

function instalarCanal(servidor, segredo) {
  const assinantes = new Map();
  function conectar(ws) {
    const encerrar = setTimeout(() => ws.close(1008), 5000);
    ws.once('message', raw => {
      clearTimeout(encerrar);
      try {
        const [dados, assinatura] = String(raw).split('.');
        if (!assinaturaValida(dados, assinatura, segredo)) throw Error();
        const t = JSON.parse(Buffer.from(dados, 'base64url').toString());
        const agora = Math.floor(Date.now() / 1000);
        if (!Number.isSafeInteger(t.escola) || !Number.isSafeInteger(t.usuario) ||
            !Array.isArray(t.departamentos) || !Number.isSafeInteger(t.expira) || t.expira <= agora || t.expira > agora + 120) throw Error();
        assinantes.set(ws, t);
        const expirar = setTimeout(() => ws.close(1000), (t.expira - agora) * 1000);
        ws.once('close', () => { clearTimeout(expirar); assinantes.delete(ws); });
        ws.send('pronto');
      } catch { ws.close(1008); }
    });
    ws.once('close', () => clearTimeout(encerrar));
  }
  function publicar(req, res) {
    if (req.method !== 'POST' || req.url !== '/educaconnect/evento') { res.writeHead(404).end(); return; }
    let corpo = '';
    req.on('data', trecho => {
      corpo += trecho;
      if (corpo.length > 1024) req.destroy();
    });
    req.on('end', () => {
      if (!assinaturaValida(corpo, req.headers['x-educaconnect'], segredo)) { res.writeHead(403).end(); return; }
      try {
        const evento = JSON.parse(corpo);
        if (Math.abs(Date.now()/1000 - evento.hora) > 30 || !Number.isInteger(evento.hora)) throw Error();
        for (const [ws,t] of assinantes) {
          if (t.escola === evento.escola && t.departamentos.includes(evento.departamento) && ws.readyState === 1) ws.send('atualizar');
        }
        res.writeHead(204).end();
      } catch { res.writeHead(400).end(); }
    });
  }
  servidor.on('request', publicar);
  return conectar;
}

module.exports = { instalarCanal, assinaturaValida };
