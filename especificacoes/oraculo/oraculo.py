#!/usr/bin/env python3
"""Oráculo de notas da Educa.

Calcula, a partir da REGRA DE APROVAÇÃO e das notas lançadas, o resultado que o
sistema DEVERIA mostrar. Não lê nada do sistema. Serve para o esperado de todo
teste e para conferir as saídas (boletim, fechamento, ficha, histórico, ata,
conselho e portal).

Uso:
  python3 oraculo.py --regra regra-2020.json --notas melissa-2020.csv
  python3 oraculo.py --regra regra-2020.json --notas melissa-2020.csv --obtido obtido.csv
  python3 oraculo.py --regra regra-A.json --notas sondas.csv --conselho conselho.csv

Formato das notas (CSV, uma linha por aluno × componente × período):
  aluno,componente,area,periodo,AP,PT,TA,REC,faltas,aulas
  - periodo: 1, 2, 3... ou RF (na linha RF, a nota vai na coluna REC)
  - area: opcional (ex.: "Língua Portuguesa" para Gramática, Leitura e Produção)
  - instrumento vazio = não lançado; REC vazia = não fez
  - faltas/aulas: opcionais, somadas no ano por componente

Situações especiais (opcional, CSV): aluno,componente,tipo
  tipo: dispensado | transferido | nao_compareceu   (componente "*" = aluno todo)

Conselho (opcional, CSV): aluno,decisao   (aprovado_conselho | retido | manter)

Opções da regra (JSON) ligadas às decisões de 08/12/2026:
  arredondamento: half_up (0,05 sobe) | truncar | para_cima | meio_ponto (de 0,5 em 0,5)
  arredondamento_escopo: cada_media (padrão: arredonda cada média e calcula a próxima
                         com o valor arredondado) | so_final (conta inteira sem arredondar;
                         arredonda só a nota final)
  rec_final.efeito: maior | media | media_sem_baixar (= maior(MA; (MA + RF) / 2))
  rotulos_oficiais: nome do resultado nos documentos oficiais e no portal; padrão
                    {"aprovado_conselho": "Aprovado"} (o conselho fica no registro interno)

Obtido (opcional, CSV): aluno,componente,saida,nf,situacao
  Compara o que cada tela mostrou com o esperado e lista as divergências.
"""
import argparse
import csv
import json
import sys
from decimal import Decimal, ROUND_HALF_UP, ROUND_DOWN, ROUND_UP

D = Decimal


def dec(v):
    v = (v or "").strip().replace(",", ".")
    if v in ("", "-", "—"):
        return None
    return D(v)


def fmt(v, casas=2):
    if v is None:
        return "—"
    q = D(1).scaleb(-casas)
    return str(v.quantize(q, rounding=ROUND_HALF_UP)).replace(".", ",")


class Regra:
    def __init__(self, d):
        self.nome = d.get("nome", "")
        self.periodos = int(d["periodos"])
        self.media = D(str(d["media_minima"]))
        self.casas = int(d.get("casas", 1))
        self.arred = d.get("arredondamento", "half_up")  # half_up | truncar | para_cima | meio_ponto
        self.escopo = d.get("arredondamento_escopo", "cada_media")  # cada_media | so_final
        self.freq_min = D(str(d.get("frequencia_minima", 75)))
        self.freq_modo = d.get("frequencia_modo", "componente")  # componente | total
        self.pesos = d.get("pesos")  # {"AP":3,"PT":5,"TA":2} ou None = média simples
        pp = d.get("pesos_periodos")  # [3,3,4] ou None = média simples dos períodos
        self.pesos_periodos = [D(str(x)) for x in pp] if pp else None
        rp = d.get("rec_periodo", {})
        self.rec_efeito = rp.get("efeito", "maior")  # maior | menor_nota | media | soma
        self.rec_limiar = D(str(rp.get("abaixo_de", d["media_minima"])))
        self.rec_teto = D(str(rp["teto"])) if rp.get("teto") is not None else None
        rf = d.get("rec_final")
        self.rf_efeito = rf.get("efeito") if rf else None  # maior | media
        self.rf_limiar = D(str(rf.get("abaixo_de", d["media_minima"]))) if rf else None
        self.rf_max_comp = rf.get("max_componentes") if rf else None
        self.media_apos_rf = D(str(rf["media_apos"])) if rf and rf.get("media_apos") is not None else self.media
        self.nota_max = D(str(d.get("nota_maxima", 10)))
        self.aprovacao_por = d.get("aprovacao_por", "parte")  # parte | area
        cs = d.get("conselho")
        self.conselho_max = cs.get("max_componentes") if cs else None
        self.conselho_freq = cs.get("aprova_por_frequencia", False) if cs else True
        self.tem_regra_conselho = cs is not None
        base = {"aprovado": "Aprovado", "aprovado_rf": "Aprovado após recuperação",
                "aprovado_conselho": "Aprovado pelo Conselho", "reprovado": "Reprovado",
                "reprovado_freq": "Reprovado por frequência", "retido": "Retido",
                "retido_freq": "Retido por frequência", "sem_rf": "Reprovado (sem direito à RF)",
                "transferido": "Transferido", "nao_compareceu": "Não compareceu",
                "deixou_de_frequentar": "Deixou de frequentar", "nao_avaliado": "Não avaliado",
                "dispensado": "Dispensado", "aguardando_rf": "Aguardando RF"}
        base.update(d.get("rotulos", {}))
        self.rot = base
        ofi = {"aprovado_conselho": "Aprovado"}
        ofi.update(d.get("rotulos_oficiais", {}))
        self.oficial = {self.rot[k]: ofi.get(k, self.rot[k]) for k in self.rot}

    def rotulo_oficial(self, interno):
        return self.oficial.get(interno, interno)

    def r(self, v, modo):
        """Arredonda conforme a regra. modo 'medias': cada média (ou nada, se o escopo
        for 'so_final'); 'final': a nota final; 'bruto': nunca."""
        if v is None or modo == "bruto" or (modo == "medias" and self.escopo == "so_final"):
            return v
        q = D(1).scaleb(-self.casas)
        if self.arred == "meio_ponto":
            return ((v * 2).quantize(D(1), rounding=ROUND_HALF_UP) / 2).quantize(q)
        modo_q = {"half_up": ROUND_HALF_UP, "truncar": ROUND_DOWN, "para_cima": ROUND_UP}[self.arred]
        return v.quantize(q, rounding=modo_q)


def media_instrumentos(regra, inst):
    vals = {k: v for k, v in inst.items() if v is not None}
    if not vals:
        return None
    if regra.pesos:
        tot = sum(D(str(regra.pesos[k])) for k in vals)
        return sum(v * D(str(regra.pesos[k])) for k, v in vals.items()) / tot
    return sum(vals.values()) / len(vals)


def calcula_periodos(regra, per, modo, avisos):
    """MT e MF de cada período e a MA. per: {n: {"inst": {...}, "rec": D|None}}."""
    mts, mfs = {}, {}
    for n in range(1, regra.periodos + 1):
        p = per.get(n)
        if not p:
            mts[n] = mfs[n] = None
            continue
        mt = regra.r(media_instrumentos(regra, p["inst"]), modo)
        rec = p["rec"]
        mf = mt
        if rec is not None and mt is not None:
            if mt >= regra.rec_limiar:
                avisos.add(f"REC do período {n} lançada para quem não precisava (MT {fmt(mt)})")
            else:
                if regra.rec_efeito == "maior":
                    mf = max(mt, rec)
                elif regra.rec_efeito == "media":
                    mf = (mt + rec) / 2
                    if mf < mt:
                        avisos.add(f"DÚVIDA D2: no período {n}, (MT+REC)/2 baixa a nota ({fmt(mt)} → {fmt(mf)})")
                elif regra.rec_efeito == "soma":
                    mf = min(mt + rec, regra.nota_max)
                    avisos.add("DÚVIDA D4: efeito 'soma' da REC sem teto definido; usei a nota máxima")
                elif regra.rec_efeito == "menor_nota":
                    inst = dict(p["inst"])
                    k = min((k for k in inst if inst[k] is not None), key=lambda k: inst[k])
                    empate = [x for x in inst if inst[x] is not None and inst[x] == inst[k]]
                    if len(empate) > 1 and regra.pesos and len({regra.pesos[x] for x in empate}) > 1:
                        avisos.add(f"DÚVIDA D5: período {n}, menor nota empatada em {', '.join(empate)} com pesos "
                                   f"diferentes; a REC substituiu {k} (qual a regra?)")
                    if rec > inst[k]:
                        inst[k] = rec
                    mf = media_instrumentos(regra, inst)
                if regra.rec_teto is not None and mf > mt:
                    mf = max(mt, min(mf, regra.rec_teto))
            mf = regra.r(mf, modo)
        mts[n], mfs[n] = mt, mf
    validos = [(n, v) for n, v in mfs.items() if v is not None]
    ma = None
    if validos:
        if regra.pesos_periodos:
            pesos = [regra.pesos_periodos[n - 1] for n, _ in validos]
            ma = sum(v * w for (_, v), w in zip(validos, pesos)) / sum(pesos)
        else:
            ma = sum(v for _, v in validos) / len(validos)
        ma = regra.r(ma, modo)
    if validos and len(validos) < regra.periodos:
        avisos.add(f"Notas incompletas: {len(validos)} de {regra.periodos} períodos")
    return {"MT": mts, "MF": mfs, "MA": ma}


def aplica_rf(regra, c, rf, pode_rf, modo, avisos):
    ma = c["MA"]
    abaixo = ma is not None and regra.rf_efeito is not None and ma < regra.rf_limiar
    convocado = abaixo and pode_rf
    nf = ma
    if rf is not None and not convocado:
        avisos.add(f"RF lançada para quem não devia ser convocado (MA {fmt(ma)})")
    if convocado and rf is not None:
        if regra.rf_efeito == "maior":
            nf = max(ma, rf)
        elif regra.rf_efeito == "media_sem_baixar":
            nf = max(ma, (ma + rf) / 2)
        else:
            nf = (ma + rf) / 2
            if nf < ma and regra.media_apos_rf == regra.media:
                avisos.add(f"DÚVIDA D2: (Média+RF)/2 baixa a nota ({fmt(ma)} → {fmt(nf)})")
        nf = regra.r(nf, modo)
    if modo == "medias" and regra.escopo == "so_final":
        nf = regra.r(nf, "final")
    return dict(c, convocado_rf=convocado, abaixo_sem_rf=abaixo and not pode_rf, RF=rf, NF=nf)


def situacao_componente(regra, c, freq):
    R = regra.rot
    if c["NF"] is None:
        return R["nao_avaliado"]
    if regra.freq_modo == "componente" and freq is not None and freq < regra.freq_min:
        return R["reprovado_freq"]
    if c["abaixo_sem_rf"]:
        return R["sem_rf"]
    if c["convocado_rf"]:
        if c["RF"] is None:
            return R["aguardando_rf"]
        return R["aprovado_rf"] if c["NF"] >= regra.media_apos_rf else R["reprovado"]
    return R["aprovado"] if c["NF"] >= regra.media else R["reprovado"]


def carrega_notas(path):
    alunos = {}
    with open(path, encoding="utf-8") as f:
        for row in csv.DictReader(f):
            a = alunos.setdefault(row["aluno"].strip(), {})
            comp = a.setdefault(row["componente"].strip(), {
                "area": (row.get("area") or "").strip(), "per": {}, "rf": None,
                "faltas": D(0), "aulas": D(0), "tem_freq": False})
            per = row["periodo"].strip().upper()
            if (row.get("aulas") or "").strip():
                comp["faltas"] += dec(row.get("faltas")) or D(0)
                comp["aulas"] += dec(row.get("aulas"))
                comp["tem_freq"] = True
            if per == "RF":
                comp["rf"] = dec(row.get("REC"))
                continue
            inst = {k: dec(row.get(k)) for k in ("AP", "PT", "TA")}
            if any(v is not None for v in inst.values()) or dec(row.get("REC")) is not None:
                comp["per"][int(per)] = {"inst": inst, "rec": dec(row.get("REC"))}
    return alunos


def carrega_simples(path, chave, valor):
    out = {}
    if not path:
        return out
    with open(path, encoding="utf-8") as f:
        for row in csv.DictReader(f):
            out.setdefault(row[chave].strip(), []).append({k: (v or "").strip() for k, v in row.items()})
    return out


def _resolve_aluno(regra, comps, esp, modo):
    """Calcula todos os componentes de um aluno num modo de arredondamento."""
    av, base = {}, {}
    for nome, c in comps.items():
        if esp.get(nome) == "dispensado":
            continue
        av[nome] = set()
        base[nome] = calcula_periodos(regra, c["per"], modo, av[nome])
    abaixo = [n for n, b in base.items() if b["MA"] is not None and regra.rf_efeito is not None and b["MA"] < regra.rf_limiar]
    pode_rf = regra.rf_max_comp is None or len(abaixo) <= regra.rf_max_comp
    calc = {n: aplica_rf(regra, b, comps[n]["rf"], pode_rf, modo, av[n]) for n, b in base.items()}
    return calc, av, pode_rf, abaixo


def calcula(regra, alunos, especiais, conselho):
    R = regra.rot
    res = {}
    for aluno, comps in alunos.items():
        esp = {e["componente"]: e["tipo"] for e in especiais.get(aluno, [])}
        avisos_aluno = set()
        if esp.get("*") in ("transferido", "nao_compareceu", "deixou_de_frequentar"):
            res[aluno] = {"linhas": [], "resultado": R[esp["*"]], "avisos": set()}
            continue
        calc, av, pode_rf, abaixo = _resolve_aluno(regra, comps, esp, "medias")
        calc_b, _, _, _ = _resolve_aluno(regra, comps, esp, "bruto")
        # frequência
        freq_total = None
        cursados = [n for n in comps if esp.get(n) != "dispensado"]
        if regra.freq_modo == "total":
            aulas = sum(comps[n]["aulas"] for n in cursados if comps[n]["tem_freq"])
            faltas = sum(comps[n]["faltas"] for n in cursados if comps[n]["tem_freq"])
            if aulas:
                freq_total = 100 * (aulas - faltas) / aulas
        if not pode_rf:
            avisos_aluno.add(f"{len(abaixo)} componentes abaixo da média ({', '.join(abaixo)}): "
                             f"acima do limite de {regra.rf_max_comp} para a RF")
        linhas = []
        for nome, c in comps.items():
            if esp.get(nome) == "dispensado":
                linhas.append({"componente": nome, "area": c["area"], "dispensado": True})
                continue
            freq = (100 * (c["aulas"] - c["faltas"]) / c["aulas"]) if c["tem_freq"] and c["aulas"] else None
            sit = situacao_componente(regra, calc[nome], freq)
            sit_b = situacao_componente(regra, calc_b[nome], freq)
            if sit != sit_b:
                av[nome].add(f"DÚVIDA D1: arredondamento decide a situação (com arredondamento: {sit}; sem: {sit_b})")
            linhas.append({"componente": nome, "area": c["area"], "calc": calc[nome], "nf_bruta": calc_b[nome]["NF"],
                           "situacao": sit, "situacao_pre": sit, "freq": freq})
            avisos_aluno |= {f"{nome}: {a}" for a in av[nome]}
        # área × parte (dúvida D3)
        areas = {}
        for l in linhas:
            if l.get("area") and not l.get("dispensado") and l["calc"]["NF"] is not None:
                areas.setdefault(l["area"], []).append(l)
        for area, partes in areas.items():
            if len(partes) > 1:
                nf_area = sum(p["calc"]["NF"] for p in partes) / len(partes)
                sit_area = "Aprovado" if nf_area >= regra.media else "Reprovado"
                partes_rep = [p["componente"] for p in partes if p["situacao"] in (R["reprovado"], R["sem_rf"], R["reprovado_freq"])]
                if (sit_area == "Reprovado") != bool(partes_rep):
                    msg = (f"{area}: média das partes {fmt(nf_area)} ({sit_area}), "
                           f"mas por parte: {', '.join(partes_rep) or 'nenhuma reprovada'}")
                    avisos_aluno.add(("Regra da escola: aprova por parte. " if regra.aprovacao_por == "parte" else "DÚVIDA D3: ") + msg)
        ativos = [l for l in linhas if not l.get("dispensado")]
        reprov = [l["componente"] for l in ativos if l["situacao"] in (R["reprovado"], R["sem_rf"], R["reprovado_freq"])]
        freq_ok = freq_total is None or freq_total >= regra.freq_min
        if ativos and all(l["situacao"] == R["nao_avaliado"] for l in ativos):
            preliminar = R["nao_avaliado"]
        elif not freq_ok:
            preliminar = R["retido_freq"]
        elif not pode_rf:
            preliminar = R["retido"]
        elif reprov:
            preliminar = R["reprovado"]
        elif any(l["situacao"] == R["aguardando_rf"] for l in ativos):
            preliminar = R["aguardando_rf"]
            avisos_aluno.add("Resultado pendente: falta a nota da RF em " + ", ".join(
                l["componente"] for l in ativos if l["situacao"] == R["aguardando_rf"]))
        elif any(l["calc"]["convocado_rf"] for l in ativos):
            preliminar = R["aprovado_rf"]
        else:
            preliminar = R["aprovado"]
        # conselho
        decisao = (conselho.get(aluno) or [{}])[0].get("decisao", "")
        if regra.tem_regra_conselho:
            elegivel = (bool(reprov) and pode_rf and (freq_ok or regra.conselho_freq)
                        and (regra.conselho_max is None or len(reprov) <= regra.conselho_max))
        else:
            elegivel = True
        if decisao and not reprov:
            avisos_aluno.add(f"Decisão do conselho ({decisao}) em aluno sem reprovação no ano")
        if decisao and regra.tem_regra_conselho and not elegivel:
            avisos_aluno.add(f"Decisão do conselho ({decisao}) ignorada: pela regra, o aluno não vai ao conselho")
            decisao = ""
        if regra.tem_regra_conselho and elegivel and not decisao:
            avisos_aluno.add("Vai ao conselho final: falta registrar a decisão")
        final = preliminar
        if decisao == "aprovado_conselho":
            final = R["aprovado_conselho"]
            for l in ativos:
                if l["componente"] in reprov:
                    l["situacao"] = R["aprovado_conselho"]
        elif decisao == "retido":
            final = R["retido"]
        res[aluno] = {"linhas": linhas, "preliminar": preliminar, "resultado": final, "reprovado_em": reprov,
                      "decisao": decisao, "vai_ao_conselho": elegivel and bool(reprov) and regra.tem_regra_conselho,
                      "freq_total": freq_total, "avisos": avisos_aluno}
    return res


def imprime(regra, res):
    print(f"# Esperado pelo oráculo · regra: {regra.nome}\n")
    onde = ("em cada média (MT, MF, MA, NF), e a conta seguinte usa o valor arredondado"
            if regra.escopo == "cada_media" else "só na nota final (as médias seguem sem arredondar)")
    print(f"Arredondamento {onde}, com {regra.casas} casa(s), modo {regra.arred}. "
          "A coluna 'NF sem arred.' mostra a conta sem nenhum arredondamento. Se as duas levam a situações "
          "diferentes, aparece o aviso D1 (a escola precisa saber que a escolha decide a situação).\n")
    for aluno, r in res.items():
        print(f"## {aluno}\n")
        if not r["linhas"]:
            ofi = regra.rotulo_oficial(r["resultado"])
            print(f"**Resultado do ano: {r['resultado']}**" + (f" · nos documentos oficiais: {ofi}" if ofi != r["resultado"] else "") + "\n")
            continue
        cab = ["Componente"] + [f"MT{n} / MF{n}" for n in range(1, regra.periodos + 1)] + ["MA", "RF?", "RF", "NF", "NF sem arred.", "Freq.", "Situação"]
        print("| " + " | ".join(cab) + " |")
        print("|" + "---|" * len(cab))
        for l in r["linhas"]:
            if l.get("dispensado"):
                print(f"| {l['componente']} | " + " | ".join(["—"] * (len(cab) - 2)) + " | Dispensado |")
                continue
            c = l["calc"]
            cols = [l["componente"]]
            for n in range(1, regra.periodos + 1):
                mt, mf = c["MT"][n], c["MF"][n]
                cols.append(fmt(mt) if mt == mf else f"{fmt(mt)} → **{fmt(mf)}**")
            cols += [fmt(c["MA"]), "sim" if c["convocado_rf"] else "não", fmt(c["RF"]), f"**{fmt(c['NF'])}**", fmt(l["nf_bruta"]),
                     (fmt(l["freq"], 1) + "%") if l["freq"] is not None else "—",
                     l["situacao"] if l["situacao"] == l["situacao_pre"] else f"{l['situacao']} (antes do conselho: {l['situacao_pre']})"]
            print("| " + " | ".join(cols) + " |")
        rep = ", ".join(r["reprovado_em"]) or "nenhuma"
        if r.get("freq_total") is not None:
            print(f"\nFrequência total no ano: **{fmt(r['freq_total'], 1)}%** (mínimo {fmt(regra.freq_min, 0)}%)")
        print(f"\n**Preliminar do ano: {r['preliminar']}** (reprovado em: {rep})")
        if r.get("vai_ao_conselho"):
            print("Vai ao conselho final pela regra da escola.")
        if r["decisao"]:
            print(f"**Depois do conselho ({r['decisao']}): {r['resultado']}**. As notas NÃO mudam.")
        ofi = regra.rotulo_oficial(r["resultado"])
        if ofi != r["resultado"]:
            print(f"Nos documentos oficiais e no portal: **{ofi}** (\"{r['resultado']}\" é registro interno; "
                  f"vale também para as matérias com essa situação).")
        if r["avisos"]:
            print("\nAvisos e dúvidas:")
            for a in sorted(r["avisos"]):
                print(f"- {a}")
        print()


SAIDAS_OFICIAIS = ("boletim", "histórico", "historico", "portal", "ficha", "declara")


def compara(regra, res, path):
    tol = D(1).scaleb(-regra.casas) / 2
    divergencias, conferidos = [], 0
    with open(path, encoding="utf-8") as f:
        for row in csv.DictReader(f):
            aluno, comp, saida = row["aluno"].strip(), row["componente"].strip(), row["saida"].strip()
            r = res.get(aluno)
            if not r:
                divergencias.append((aluno, comp, saida, "aluno fora do oráculo", "", ""))
                continue
            oficial = any(k in saida.lower() for k in SAIDAS_OFICIAIS)
            rot = regra.rotulo_oficial if oficial else (lambda x: x)
            if comp in ("*", "ANO"):
                obt = row.get("situacao", "").strip()
                conferidos += 1
                if obt and obt != rot(r["resultado"]):
                    divergencias.append((aluno, "ANO", saida, "resultado", rot(r["resultado"]), obt))
                continue
            l = next((x for x in r["linhas"] if x["componente"] == comp), None)
            if not l or l.get("dispensado"):
                continue
            conferidos += 1
            nf = dec(row.get("nf"))
            if nf is not None and l["calc"]["NF"] is not None and abs(nf - l["calc"]["NF"]) > tol:
                divergencias.append((aluno, comp, saida, "nota", fmt(l["calc"]["NF"]), fmt(nf)))
            obt = (row.get("situacao") or "").strip()
            if obt and obt != rot(l["situacao"]):
                divergencias.append((aluno, comp, saida, "situação", rot(l["situacao"]), obt))
    print(f"# Conferência: {conferidos} valores conferidos, {len(divergencias)} divergência(s)\n")
    if divergencias:
        print("| Aluno | Componente | Saída | O quê | Esperado (regra) | Obtido (tela) |")
        print("|---|---|---|---|---|---|")
        for d in divergencias:
            print("| " + " | ".join(d) + " |")
    return len(divergencias)


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--regra", required=True)
    ap.add_argument("--notas", required=True)
    ap.add_argument("--especiais")
    ap.add_argument("--conselho")
    ap.add_argument("--obtido")
    a = ap.parse_args()
    with open(a.regra, encoding="utf-8") as f:
        regra = Regra(json.load(f))
    res = calcula(regra, carrega_notas(a.notas),
                  carrega_simples(a.especiais, "aluno", "tipo"),
                  carrega_simples(a.conselho, "aluno", "decisao"))
    if a.obtido:
        sys.exit(1 if compara(regra, res, a.obtido) else 0)
    imprime(regra, res)


if __name__ == "__main__":
    main()
