import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/widgets/family_header.dart';
import '../data/class_files_repository.dart';
import '../domain/class_file.dart';

class ClassFilesPage extends ConsumerWidget {
  const ClassFilesPage({required this.studentId, super.key});

  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final files = ref.watch(classFilesProvider(studentId));
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Arquivos',
        subtitle: 'Materiais disponibilizados pelo professor.',
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(classFilesProvider(studentId).future),
        child: files.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (_, _) => ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(24),
            children: [
              const Icon(Icons.cloud_off_outlined, size: 52),
              const SizedBox(height: 12),
              const Text(
                'Não foi possível carregar os arquivos.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 12),
              FilledButton.tonal(
                onPressed: () => ref.invalidate(classFilesProvider(studentId)),
                child: const Text('Tentar novamente'),
              ),
            ],
          ),
          data: (items) => items.isEmpty
              ? ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(24),
                  children: const [
                    Icon(Icons.folder_open_outlined, size: 52),
                    SizedBox(height: 12),
                    Text(
                      'Nenhum arquivo disponível para este aluno.',
                      textAlign: TextAlign.center,
                    ),
                  ],
                )
              : ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 10),
                  itemBuilder: (_, index) => _FileCard(
                    item: items[index],
                    onTap: () => _openDetail(context, items[index].id),
                  ),
                ),
        ),
      ),
    );
  }

  Future<void> _openDetail(BuildContext context, int fileId) {
    return showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (_) => _FileDetailSheet(studentId: studentId, fileId: fileId),
    );
  }
}

class _FileCard extends StatelessWidget {
  const _FileCard({required this.item, required this.onTap});

  final ClassFileSummary item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final meta = [
      if (item.subjectName.isNotEmpty) item.subjectName,
      if (item.teacherName.isNotEmpty) item.teacherName,
      if (item.createdAt != null)
        DateFormat('dd/MM/yyyy').format(item.createdAt!.toLocal()),
      if (item.attachmentsCount > 0)
        '${item.attachmentsCount} ${item.attachmentsCount == 1 ? 'anexo' : 'anexos'}',
    ].join(' · ');
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(18),
        child: Container(
          padding: const EdgeInsets.fromLTRB(14, 12, 12, 12),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            border: Border.all(color: const Color(0xFFE2E8F0)),
          ),
          child: Row(
            children: [
              Container(
                width: 42,
                height: 42,
                decoration: BoxDecoration(
                  color: const Color(0xFFEFF6FF),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(
                  Icons.folder_open_outlined,
                  color: Color(0xFF1649D8),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      item.title,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: Color(0xFF111827),
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    if (meta.isNotEmpty) ...[
                      const SizedBox(height: 2),
                      Text(
                        meta,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          color: Color(0xFF64748B),
                          fontSize: 12,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              const Icon(Icons.chevron_right, color: Color(0xFF94A3B8)),
            ],
          ),
        ),
      ),
    );
  }
}

class _FileDetailSheet extends ConsumerStatefulWidget {
  const _FileDetailSheet({required this.studentId, required this.fileId});

  final int studentId;
  final int fileId;

  @override
  ConsumerState<_FileDetailSheet> createState() => _FileDetailSheetState();
}

class _FileDetailSheetState extends ConsumerState<_FileDetailSheet> {
  int? _downloadingId;

  @override
  Widget build(BuildContext context) {
    final detail = ref.watch(
      classFileDetailProvider((
        studentId: widget.studentId,
        fileId: widget.fileId,
      )),
    );
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(20, 10, 20, 20),
        child: detail.when(
          loading: () => const SizedBox(
            height: 180,
            child: Center(child: CircularProgressIndicator()),
          ),
          error: (_, _) => const Padding(
            padding: EdgeInsets.all(24),
            child: Text(
              'Não foi possível abrir este arquivo.',
              textAlign: TextAlign.center,
            ),
          ),
          data: (file) => ConstrainedBox(
            constraints: BoxConstraints(
              maxHeight: MediaQuery.sizeOf(context).height * 0.75,
            ),
            child: ListView(
              shrinkWrap: true,
              children: [
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: const Color(0xFFCBD5E1),
                      borderRadius: BorderRadius.circular(99),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                Text(
                  file.title,
                  style: const TextStyle(
                    color: Color(0xFF111827),
                    fontWeight: FontWeight.w800,
                    fontSize: 18,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  [
                    if (file.subjectName.isNotEmpty) file.subjectName,
                    if (file.teacherName.isNotEmpty) file.teacherName,
                    if (file.createdAt != null)
                      DateFormat(
                        'dd/MM/yyyy',
                      ).format(file.createdAt!.toLocal()),
                  ].join(' · '),
                  style: const TextStyle(
                    color: Color(0xFF64748B),
                    fontWeight: FontWeight.w600,
                  ),
                ),
                if (file.description.isNotEmpty) ...[
                  const SizedBox(height: 12),
                  Text(
                    file.description,
                    style: const TextStyle(color: Color(0xFF475569)),
                  ),
                ],
                if (file.attachments.isNotEmpty) ...[
                  const SizedBox(height: 18),
                  const Text(
                    'Anexos',
                    style: TextStyle(
                      color: Color(0xFF111827),
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 8),
                  for (final attachment in file.attachments)
                    _AttachmentTile(
                      attachment: attachment,
                      downloading: _downloadingId == attachment.id,
                      enabled: _downloadingId == null,
                      onTap: () => _openAttachment(attachment),
                    ),
                ],
                if (file.videos.isNotEmpty) ...[
                  const SizedBox(height: 18),
                  const Text(
                    'Vídeos',
                    style: TextStyle(
                      color: Color(0xFF111827),
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 8),
                  for (final video in file.videos)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(
                        Icons.play_circle_outline,
                        color: Color(0xFF1649D8),
                      ),
                      title: Text(video.title),
                      trailing: const Icon(Icons.open_in_new, size: 18),
                      onTap: () => _openUrl(video.url),
                    ),
                ],
                if (file.attachments.isEmpty && file.videos.isEmpty) ...[
                  const SizedBox(height: 18),
                  const Text(
                    'Este material não possui anexos.',
                    style: TextStyle(color: Color(0xFF64748B)),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _openAttachment(ClassFileAttachment attachment) async {
    if (_downloadingId != null) return;
    setState(() => _downloadingId = attachment.id);
    try {
      final bytes = await ref
          .read(classFilesRepositoryProvider)
          .attachmentBytes(widget.studentId, attachment.id);
      if (!mounted) return;
      if (bytes.isEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Anexo vazio ou indisponível.')),
        );
        return;
      }

      final isImage = _isImage(attachment.name, attachment.extension);
      if (isImage) {
        await showDialog<void>(
          context: context,
          builder: (dialogContext) => Dialog(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    attachment.name,
                    style: const TextStyle(fontWeight: FontWeight.w800),
                  ),
                  const SizedBox(height: 12),
                  SizedBox(
                    height: 360,
                    child: Image.memory(
                      Uint8List.fromList(bytes),
                      fit: BoxFit.contain,
                    ),
                  ),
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
        return;
      }

      final saved = await _saveToDevice(attachment.name, bytes);
      if (!mounted) return;
      final opened = await OpenFilex.open(saved.path);
      if (!mounted) return;
      if (opened.type != ResultType.done) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              opened.message.isNotEmpty
                  ? 'Arquivo baixado. ${opened.message}'
                  : 'Arquivo baixado no aparelho.',
            ),
          ),
        );
      } else {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Baixado: ${attachment.name}')),
        );
      }
    } on ApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(error.message)));
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Não foi possível baixar o anexo.')),
      );
    } finally {
      if (mounted) setState(() => _downloadingId = null);
    }
  }

  Future<File> _saveToDevice(String name, List<int> bytes) async {
    final safeName = name.trim().isEmpty
        ? 'anexo_${DateTime.now().millisecondsSinceEpoch}'
        : name.replaceAll(RegExp(r'[\\/:*?"<>|]'), '_');
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/$safeName');
    await file.writeAsBytes(bytes, flush: true);
    return file;
  }

  Future<void> _openUrl(String url) async {
    final uri = Uri.tryParse(url);
    if (uri == null) return;
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  bool _isImage(String name, String? extension) {
    final ext = (extension ?? '').toLowerCase();
    if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'].contains(ext)) {
      return true;
    }
    final lower = name.toLowerCase();
    return lower.endsWith('.jpg') ||
        lower.endsWith('.jpeg') ||
        lower.endsWith('.png') ||
        lower.endsWith('.gif') ||
        lower.endsWith('.webp');
  }
}

class _AttachmentTile extends StatelessWidget {
  const _AttachmentTile({
    required this.attachment,
    required this.downloading,
    required this.enabled,
    required this.onTap,
  });

  final ClassFileAttachment attachment;
  final bool downloading;
  final bool enabled;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: const Color(0xFFF8FAFC),
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        onTap: enabled && !downloading ? onTap : null,
        borderRadius: BorderRadius.circular(14),
        child: Container(
          margin: const EdgeInsets.only(bottom: 8),
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: const Color(0xFFE2E8F0)),
          ),
          child: Row(
            children: [
              const Icon(Icons.attach_file, color: Color(0xFF1649D8)),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      attachment.name,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: Color(0xFF111827),
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    if (downloading) ...[
                      const SizedBox(height: 2),
                      const Text(
                        'Baixando no celular…',
                        style: TextStyle(
                          color: Color(0xFF1649D8),
                          fontSize: 12,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              if (downloading)
                const SizedBox(
                  width: 22,
                  height: 22,
                  child: CircularProgressIndicator(strokeWidth: 2.4),
                )
              else
                const Icon(Icons.download_outlined, color: Color(0xFF94A3B8)),
            ],
          ),
        ),
      ),
    );
  }
}
