import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

import 'package:path_provider/path_provider.dart';

/// Guarda as fotos do EducaClub no celular. A primeira vez baixa; as próximas leem do disco.
class EducaClubMidiaCache {
  final List<Completer<void>> _fila = [];
  int _baixando = 0;

  Future<Uint8List?> ler(int id) async {
    final arquivo = await _arquivo(id);
    if (!await arquivo.exists()) return null;
    final bytes = await arquivo.readAsBytes();
    if (bytes.isEmpty) {
      await arquivo.delete();
      return null;
    }
    try {
      await arquivo.setLastModified(DateTime.now());
    } catch (_) {}
    return bytes;
  }

  Future<Uint8List> obter(int id, Future<Uint8List> Function() baixar) async {
    final salva = await ler(id);
    if (salva != null) return salva;
    await _entrar();
    try {
      final deNovo = await ler(id);
      if (deNovo != null) return deNovo;
      final bytes = await baixar();
      if (bytes.isEmpty) return bytes;
      await _guardar(id, bytes);
      return bytes;
    } finally {
      _sair();
    }
  }

  Future<void> _entrar() async {
    if (_baixando < 2) {
      _baixando += 1;
      return;
    }
    final espera = Completer<void>();
    _fila.add(espera);
    await espera.future;
  }

  void _sair() {
    if (_fila.isNotEmpty) {
      _fila.removeAt(0).complete();
      return;
    }
    if (_baixando > 0) _baixando -= 1;
  }

  Future<void> _guardar(int id, Uint8List bytes) async {
    final arquivo = await _arquivo(id);
    await arquivo.parent.create(recursive: true);
    await arquivo.writeAsBytes(bytes, flush: true);
    await _podar(arquivo.parent);
  }

  Future<File> _arquivo(int id) async {
    final base = await getApplicationCacheDirectory();
    return File('${base.path}/educaclub/foto_$id.jpg');
  }

  Future<void> _podar(Directory pasta) async {
    final arquivos = await pasta
        .list()
        .where((item) => item is File && item.path.endsWith('.jpg'))
        .cast<File>()
        .toList();
    if (arquivos.length <= 160) return;
    final datas = <File, DateTime>{};
    for (final arquivo in arquivos) {
      datas[arquivo] = (await arquivo.stat()).modified;
    }
    arquivos.sort((a, b) => datas[a]!.compareTo(datas[b]!));
    final excesso = arquivos.length - 120;
    for (var i = 0; i < excesso; i++) {
      await arquivos[i].delete();
    }
  }
}
