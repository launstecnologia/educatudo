import 'dart:io';
import 'dart:typed_data';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/widgets/family_header.dart';
import '../data/documents_repository.dart';
import '../domain/family_documents.dart';

class DocumentsPage extends ConsumerStatefulWidget {
  const DocumentsPage({required this.studentId, super.key});

  final int studentId;

  @override
  ConsumerState<DocumentsPage> createState() => _DocumentsPageState();
}

class _DocumentsPageState extends ConsumerState<DocumentsPage>
    with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(length: 3, vsync: this);
  bool _busy = false;
  bool _savingHealth = false;
  String? _uploadingType;
  HealthRecord? _healthBaseline;

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(documentsProvider(widget.studentId));
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Documentos',
        subtitle: 'Envie o que ainda está pendente.',
      ),
      body: Column(
        children: [
          Material(
            color: Colors.white,
            child: TabBar(
              controller: _tabs,
              labelColor: const Color(0xFF1649D8),
              unselectedLabelColor: const Color(0xFF64748B),
              indicatorColor: const Color(0xFF1649D8),
              tabs: const [
                Tab(text: 'Arquivos'),
                Tab(text: 'Ficha'),
                Tab(text: 'Declarações'),
              ],
            ),
          ),
          Expanded(
            child: state.when(
              skipLoadingOnReload: true,
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (error, _) => _Message(
                icon: Icons.cloud_off_outlined,
                text: error is ApiException
                    ? error.message
                    : 'Não foi possível carregar os documentos.',
                action: 'Tentar de novo',
                onAction: () => ref.invalidate(documentsProvider(widget.studentId)),
              ),
              data: (documents) => TabBarView(
                controller: _tabs,
                children: [
                  _FilesTab(
                    documents: documents,
                    busy: _busy,
                    uploadingType: _uploadingType,
                    onSend: _sendDocument,
                    onOpen: _openFile,
                  ),
                  _HealthTab(
                    record: documents.health,
                    available: documents.available,
                    busy: _busy || _savingHealth,
                    saving: _savingHealth,
                    onSave: _saveHealth,
                  ),
                  _DeclarationsTab(
                    documents: documents,
                    busy: _busy,
                    onAccept: _accept,
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _openFile(FamilyFile file) async {
    if (_busy) return;
    _busy = true;
    setState(() {});
    try {
      final bytes = await ref
          .read(documentsRepositoryProvider)
          .fileBytes(widget.studentId, file.id);
      if (!mounted || bytes.isEmpty) return;
      await showDialog<void>(
        context: context,
        builder: (dialogContext) => Dialog(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(file.title, style: const TextStyle(fontWeight: FontWeight.w800)),
                const SizedBox(height: 12),
                if (_isImage(file.name))
                  SizedBox(
                    height: 360,
                    child: Image.memory(Uint8List.fromList(bytes), fit: BoxFit.contain),
                  )
                else
                  const Text('PDF enviado para a escola.'),
                const SizedBox(height: 12),
                TextButton(
                  onPressed: () => Navigator.pop(dialogContext),
                  child: const Text('Fechar'),
                ),
              ],
            ),
          ),
        ),
      );
    } on ApiException catch (error) {
      _toast(error.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _sendDocument(FamilyFile file) async {
    if (_busy) return;
    if (file.type.isEmpty) {
      _toast('Não foi possível identificar o documento.');
      return;
    }
    final choice = await showModalBottomSheet<String>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (sheetContext) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(8, 8, 8, 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 40,
                height: 4,
                margin: const EdgeInsets.only(bottom: 8),
                decoration: BoxDecoration(
                  color: const Color(0xFFE2E8F0),
                  borderRadius: BorderRadius.circular(4),
                ),
              ),
              ListTile(
                leading: const Icon(Icons.photo_library_outlined, color: Color(0xFF1649D8)),
                title: const Text('Foto da galeria'),
                subtitle: const Text('JPG ou PNG'),
                onTap: () => Navigator.pop(sheetContext, 'photo'),
              ),
              ListTile(
                leading: const Icon(Icons.folder_open_outlined, color: Color(0xFF1649D8)),
                title: const Text('Arquivo'),
                subtitle: const Text('PDF, JPG, PNG ou WEBP · até 10 MB'),
                onTap: () => Navigator.pop(sheetContext, 'file'),
              ),
            ],
          ),
        ),
      ),
    );
    if (!mounted || choice == null) return;
    await Future<void>.delayed(const Duration(milliseconds: 350));
    if (!mounted) return;
    String? path;
    try {
      if (choice == 'photo') {
        final photo = await ImagePicker().pickImage(
          source: ImageSource.gallery,
          maxWidth: 1600,
          imageQuality: 80,
        );
        path = photo?.path;
      } else {
        final result = await FilePicker.platform.pickFiles(withData: true);
        final picked = result?.files.single;
        if (picked != null) path = await _filePath(picked);
      }
    } catch (_) {
      _toast('Não foi possível abrir o arquivo.');
      return;
    }
    if (!mounted || path == null || path.isEmpty) return;
    final ready = await _withAllowedExtension(path);
    if (!mounted) return;
    if (ready == null) {
      _toast('Envie um PDF, JPG, PNG ou WEBP.');
      return;
    }
    await _upload(file.type, ready);
  }

  Future<String?> _withAllowedExtension(String path) async {
    const allowed = {'pdf', 'jpg', 'jpeg', 'png', 'webp'};
    final ext = path.split('/').last.contains('.') ? path.split('.').last.toLowerCase() : '';
    if (allowed.contains(ext)) return path;
    final bytes = await File(path).readAsBytes();
    final sniffed = _sniff(bytes);
    if (sniffed == null) return null;
    final target = File('${Directory.systemTemp.path}/documento.$sniffed');
    await target.writeAsBytes(bytes, flush: true);
    return target.path;
  }

  String? _sniff(List<int> bytes) {
    if (bytes.length >= 4 && bytes[0] == 0x25 && bytes[1] == 0x50 && bytes[2] == 0x44 && bytes[3] == 0x46) {
      return 'pdf';
    }
    if (bytes.length >= 3 && bytes[0] == 0xFF && bytes[1] == 0xD8 && bytes[2] == 0xFF) return 'jpg';
    if (bytes.length >= 8 &&
        bytes[0] == 0x89 &&
        bytes[1] == 0x50 &&
        bytes[2] == 0x4E &&
        bytes[3] == 0x47) {
      return 'png';
    }
    if (bytes.length >= 12 &&
        bytes[0] == 0x52 &&
        bytes[1] == 0x49 &&
        bytes[2] == 0x46 &&
        bytes[3] == 0x46) {
      return 'webp';
    }
    return null;
  }

  Future<String?> _filePath(PlatformFile file) async {
    final current = file.path;
    if (current != null && current.isNotEmpty) return current;
    final bytes = file.bytes;
    if (bytes == null || bytes.isEmpty) return null;
    final name = file.name.trim().isEmpty ? 'documento' : file.name.trim();
    final target = File('${Directory.systemTemp.path}/$name');
    await target.writeAsBytes(bytes, flush: true);
    return target.path;
  }

  Future<void> _upload(String type, String path) async {
    if (_busy || type.isEmpty) return;
    _busy = true;
    _uploadingType = type;
    setState(() {});
    try {
      await ref.read(documentsRepositoryProvider).upload(widget.studentId, type, path);
      ref.invalidate(documentsProvider(widget.studentId));
      _toast('Documento anexado.');
    } catch (error) {
      _toast(
        error is ApiException
            ? error.message
            : 'Não foi possível enviar o documento.',
      );
    } finally {
      if (mounted) {
        setState(() {
          _busy = false;
          _uploadingType = null;
        });
      }
    }
  }

  Future<void> _saveHealth(HealthRecord record) async {
    if (_busy || _savingHealth) return;
    final saved = _healthBaseline ??
        ref.read(documentsProvider(widget.studentId)).value?.health ??
        HealthRecord.empty;
    if (saved.sameContent(record)) {
      _toast('Nenhuma alteração para salvar.');
      return;
    }
    _busy = true;
    _savingHealth = true;
    setState(() {});
    try {
      await ref.read(documentsRepositoryProvider).saveHealth(widget.studentId, record);
      _healthBaseline = record;
      ref.invalidate(documentsProvider(widget.studentId));
      _toast('Ficha de saúde salva.');
    } on ApiException catch (error) {
      _toast(error.message);
    } finally {
      if (mounted) {
        setState(() {
          _busy = false;
          _savingHealth = false;
        });
      }
    }
  }

  Future<void> _accept(int declarationId) async {
    if (_busy) return;
    _busy = true;
    setState(() {});
    try {
      await ref.read(documentsRepositoryProvider).accept(widget.studentId, declarationId);
      ref.invalidate(documentsProvider(widget.studentId));
    } on ApiException catch (error) {
      _toast(error.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _toast(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }
}


const _pendingChecklist = [
  FamilyFile(id: 0, type: 'rg', title: 'RG (cópia)', name: '', status: 'pendente', canAttach: true),
  FamilyFile(id: 0, type: 'cpf', title: 'CPF/CIN (cópia)', name: '', status: 'pendente', canAttach: true),
  FamilyFile(id: 0, type: 'certidao_nascimento', title: 'Certidão de nascimento', name: '', status: 'pendente', canAttach: true),
  FamilyFile(id: 0, type: 'comprovante_residencia', title: 'Comprovante de residência', name: '', status: 'pendente', canAttach: true),
  FamilyFile(id: 0, type: 'foto_3x4', title: 'Foto 3x4', name: '', status: 'pendente', canAttach: true),
  FamilyFile(id: 0, type: 'historico_escolar', title: 'Histórico escolar', name: '', status: 'pendente', canAttach: true),
  FamilyFile(id: 0, type: 'declaracao_transferencia', title: 'Declaração de transferência', name: '', status: 'pendente', canAttach: true),
  FamilyFile(id: 0, type: 'carteira_vacinacao', title: 'Carteira de vacinação', name: '', status: 'pendente', canAttach: true),
  FamilyFile(id: 0, type: 'laudo_medico', title: 'Laudo médico / AEE', name: '', status: 'pendente', canAttach: true),
  FamilyFile(id: 0, type: 'documento_responsavel', title: 'Documento do responsável', name: '', status: 'pendente', canAttach: true),
];

class _FilesTab extends StatelessWidget {
  const _FilesTab({
    required this.documents,
    required this.busy,
    required this.uploadingType,
    required this.onSend,
    required this.onOpen,
  });

  final FamilyDocuments documents;
  final bool busy;
  final String? uploadingType;
  final Future<void> Function(FamilyFile file) onSend;
  final Future<void> Function(FamilyFile file) onOpen;

  @override
  Widget build(BuildContext context) {
    final files = documents.files.isEmpty ? _pendingChecklist : documents.files;
    final pending = files.where((file) => file.canAttach).length;
    final ordered = [
      ...files.where((file) => file.canAttach),
      ...files.where((file) => !file.canAttach),
    ];
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
      children: [
        Container(
          width: double.infinity,
          margin: const EdgeInsets.only(bottom: 16),
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: const Color(0xFF1649D8),
            borderRadius: BorderRadius.circular(16),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                pending == 0 ? 'Tudo enviado' : '$pending pendente${pending == 1 ? '' : 's'}',
                style: const TextStyle(
                  color: Colors.white,
                  fontWeight: FontWeight.w800,
                  fontSize: 18,
                ),
              ),
              const SizedBox(height: 6),
              const Text(
                'Toque em Enviar documento, escolha uma foto ou um arquivo. A escola recebe no detalhe do aluno.',
                style: TextStyle(color: Colors.white, height: 1.35),
              ),
            ],
          ),
        ),
        ...ordered.map(_fileCard),
      ],
    );
  }

  Widget _fileCard(FamilyFile file) {
    final uploading = busy && uploadingType == file.type;
    final pending = file.canAttach;
    final color = switch (file.status) {
      'entregue' => const Color(0xFF15803D),
      'dispensado' => const Color(0xFF64748B),
      _ => const Color(0xFFB45309),
    };
    final background = switch (file.status) {
      'entregue' => const Color(0xFFDCFCE7),
      'dispensado' => const Color(0xFFF1F5F9),
      _ => const Color(0xFFFFF7ED),
    };
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: background,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(
                  pending ? Icons.upload_file_outlined : Icons.task_alt,
                  color: color,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  file.title,
                  style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: background,
                  borderRadius: BorderRadius.circular(99),
                ),
                child: Text(
                  _statusLabel(file.status),
                  style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w700),
                ),
              ),
            ],
          ),
          if (file.name.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text(file.name, style: const TextStyle(color: Color(0xFF64748B), fontSize: 13)),
          ],
          if (uploading) ...[
            const SizedBox(height: 14),
            const LinearProgressIndicator(color: Color(0xFF1649D8)),
            const SizedBox(height: 8),
            const Text('Enviando documento...', style: TextStyle(color: Color(0xFF1649D8))),
          ] else if (pending) ...[
            const SizedBox(height: 14),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: busy ? null : () => onSend(file),
                icon: const Icon(Icons.add),
                label: const Text('Enviar documento'),
              ),
            ),
          ] else if (file.id > 0 && file.name.isNotEmpty) ...[
            const SizedBox(height: 8),
            TextButton(
              onPressed: busy ? null : () => onOpen(file),
              child: const Text('Abrir arquivo'),
            ),
          ],
        ],
      ),
    );
  }
}

class _HealthTab extends StatefulWidget {
  const _HealthTab({
    required this.record,
    required this.available,
    required this.busy,
    required this.saving,
    required this.onSave,
  });

  final HealthRecord? record;
  final bool available;
  final bool busy;
  final bool saving;
  final Future<void> Function(HealthRecord record) onSave;

  @override
  State<_HealthTab> createState() => _HealthTabState();
}

class _HealthTabState extends State<_HealthTab> {
  static const _labels = {
    'plano_saude': 'Plano de saúde',
    'plano_saude_numero': 'Nº da carteirinha',
    'hospital_referencia': 'Hospital de referência',
    'alergias': 'Alergias',
    'medicamentos_uso': 'Medicamentos de uso contínuo',
    'condicoes_cronicas': 'Condições crônicas / cuidados especiais',
    'deficiencias_obs': 'Acessibilidade / deficiência',
    'contato_emergencia_nome': 'Emergência — nome',
    'contato_emergencia_telefone': 'Emergência — telefone',
    'contato_emergencia_parentesco': 'Emergência — parentesco',
    'restricoes_alimentares': 'Restrições alimentares',
    'alimentacao_obs': 'Observações de alimentação',
    'transporte_rota': 'Rota / linha',
    'transporte_ponto': 'Ponto de embarque',
    'transporte_responsavel': 'Responsável / motorista',
    'transporte_telefone': 'Telefone do transporte',
    'observacoes_gerais': 'Observações gerais',
  };
  static const _long = {
    'alergias',
    'medicamentos_uso',
    'condicoes_cronicas',
    'deficiencias_obs',
    'restricoes_alimentares',
    'alimentacao_obs',
    'observacoes_gerais',
  };

  late final Map<String, TextEditingController> _fields = {
    for (final field in _labels.keys)
      field: TextEditingController(text: widget.record?.text(field) ?? ''),
  };
  late String _blood = widget.record?.text('tipo_sanguineo') ?? '';
  late String _transport = widget.record?.text('transporte_tipo') ?? '';
  late bool _usesTransport = widget.record?.usesTransport ?? false;

  @override
  void didUpdateWidget(covariant _HealthTab oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.record?.updatedAt == oldWidget.record?.updatedAt) return;
    _blood = widget.record?.text('tipo_sanguineo') ?? '';
    _transport = widget.record?.text('transporte_tipo') ?? '';
    _usesTransport = widget.record?.usesTransport ?? false;
    for (final entry in _fields.entries) {
      entry.value.text = widget.record?.text(entry.key) ?? '';
    }
  }

  @override
  void dispose() {
    for (final controller in _fields.values) {
      controller.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
      children: [
        if (!widget.available) const _Unavailable(),
        _Card(
          title: 'Ficha do aluno',
          subtitle: widget.record?.updatedAt != null
              ? 'Atualizada em ${formatWhen(widget.record?.updatedAt)}'
              : 'Os mesmos campos da ficha complementar no detalhe do aluno.',
          child: Column(
            children: [
              _drop('Tipo sanguíneo', _blood, const ['', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], (value) {
                setState(() => _blood = value);
              }),
              ..._labels.entries.map(
                (entry) => _field(entry.value, _fields[entry.key]!, lines: _long.contains(entry.key) ? 2 : 1),
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: const Text('Utiliza transporte escolar'),
                value: _usesTransport,
                onChanged: (value) => setState(() => _usesTransport = value),
              ),
              _drop('Tipo de transporte', _transport, const ['', 'escolar', 'publico', 'proprio', 'a_pe'], (value) {
                setState(() => _transport = value);
              }, labels: const {
                '': 'Não informado',
                'escolar': 'Van/Ônibus escolar',
                'publico': 'Transporte público',
                'proprio': 'Próprio / familiar',
                'a_pe': 'A pé / bicicleta',
              }),
              const SizedBox(height: 12),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: widget.busy ? null : _submit,
                  child: widget.saving
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                        )
                      : const Text('Salvar ficha'),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _field(String label, TextEditingController controller, {int lines = 1}) {
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: TextField(
        controller: controller,
        minLines: lines,
        maxLines: lines,
        textInputAction: TextInputAction.done,
        onTapOutside: (_) => FocusManager.instance.primaryFocus?.unfocus(),
        onEditingComplete: () => FocusManager.instance.primaryFocus?.unfocus(),
        decoration: InputDecoration(labelText: label),
      ),
    );
  }

  Widget _drop(
    String label,
    String value,
    List<String> options,
    ValueChanged<String> onChanged, {
    Map<String, String>? labels,
  }) {
    final current = options.contains(value) ? value : '';
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: DropdownButtonFormField<String>(
        initialValue: current,
        decoration: InputDecoration(labelText: label),
        items: [
          for (final option in options)
            DropdownMenuItem(
              value: option,
              child: Text(labels?[option] ?? (option.isEmpty ? 'Não informado' : option)),
            ),
        ],
        onChanged: (next) => onChanged(next ?? ''),
      ),
    );
  }

  Future<void> _submit() {
    FocusManager.instance.primaryFocus?.unfocus();
    if (widget.busy) return Future.value();
    final values = {
      for (final entry in _fields.entries) entry.key: entry.value.text.trim(),
      'tipo_sanguineo': _blood,
      'transporte_tipo': _transport,
    };
    return widget.onSave(
      HealthRecord(
        values: values,
        usesTransport: _usesTransport,
        hash: '',
        updatedAt: null,
      ),
    );
  }
}

String _statusLabel(String status) {
  switch (status) {
    case 'entregue':
      return 'Entregue';
    case 'dispensado':
      return 'Dispensado';
    default:
      return 'Pendente';
  }
}


class _DeclarationsTab extends StatelessWidget {
  const _DeclarationsTab({
    required this.documents,
    required this.busy,
    required this.onAccept,
  });

  final FamilyDocuments documents;
  final bool busy;
  final Future<void> Function(int declarationId) onAccept;

  @override
  Widget build(BuildContext context) {
    if (documents.declarations.isEmpty) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(16),
        children: [
          if (!documents.available) const _Unavailable(),
          const _Message(
            icon: Icons.draw_outlined,
            text: 'A escola ainda não publicou declarações para aceitar.',
          ),
        ],
      );
    }
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
      children: [
        if (!documents.available) const _Unavailable(),
        ...documents.declarations.map((item) {
          return _Card(
            title: item.title,
            subtitle: item.accepted
                ? 'Aceita em ${formatWhen(item.acceptedAt)}\nHash ${item.hash ?? ''}'
                : 'Versão ${item.version}',
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(item.text),
                const SizedBox(height: 12),
                if (item.accepted)
                  const Text(
                    'Aceite registrado.',
                    style: TextStyle(
                      color: Color(0xFF15803D),
                      fontWeight: FontWeight.w700,
                    ),
                  )
                else
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton(
                      onPressed: busy ? null : () => onAccept(item.id),
                      child: const Text('Aceitar'),
                    ),
                  ),
              ],
            ),
          );
        }),
      ],
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({required this.title, required this.subtitle, this.child});

  final String title;
  final String subtitle;
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
          if (subtitle.isNotEmpty) ...[
            const SizedBox(height: 6),
            Text(subtitle, style: const TextStyle(color: Color(0xFF64748B), fontSize: 13)),
          ],
          if (child != null) ...[const SizedBox(height: 12), child!],
        ],
      ),
    );
  }
}

class _Unavailable extends StatelessWidget {
  const _Unavailable();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: const Color(0xFFFFF7ED),
        borderRadius: BorderRadius.circular(12),
      ),
      child: const Text(
        'Os documentos da família ainda não estão disponíveis nesta escola.',
      ),
    );
  }
}

class _Message extends StatelessWidget {
  const _Message({required this.icon, required this.text, this.action, this.onAction});

  final IconData icon;
  final String text;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 32),
      child: Column(
        children: [
          Icon(icon, size: 48, color: const Color(0xFF94A3B8)),
          const SizedBox(height: 12),
          Text(text, textAlign: TextAlign.center),
          if (action != null) ...[
            const SizedBox(height: 16),
            FilledButton.tonal(onPressed: onAction, child: Text(action!)),
          ],
        ],
      ),
    );
  }
}

bool _isImage(String name) {
  final lower = name.toLowerCase();
  return lower.endsWith('.jpg') ||
      lower.endsWith('.jpeg') ||
      lower.endsWith('.png') ||
      lower.endsWith('.webp');
}

String formatWhen(String? iso) {
  final parsed = DateTime.tryParse(iso ?? '');
  if (parsed == null) return '';
  final local = parsed.toLocal();
  String two(int value) => value.toString().padLeft(2, '0');
  return '${two(local.day)}/${two(local.month)}/${local.year} ${two(local.hour)}:${two(local.minute)}';
}
