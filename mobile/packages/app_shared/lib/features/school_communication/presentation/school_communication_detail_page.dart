import 'package:flutter/material.dart';

import '../../../core/widgets/family_header.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';

import '../data/school_communication_repository.dart';

class SchoolCommunicationDetailPage extends ConsumerStatefulWidget {
  const SchoolCommunicationDetailPage({
    required this.studentId,
    required this.communicationId,
    super.key,
  });
  final int studentId;
  final int communicationId;

  @override
  ConsumerState<SchoolCommunicationDetailPage> createState() =>
      _SchoolCommunicationDetailPageState();
}

class _SchoolCommunicationDetailPageState
    extends ConsumerState<SchoolCommunicationDetailPage> {
  final _controller = TextEditingController();
  final _picker = ImagePicker();
  String? _imagePath;
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    _controller.addListener(_onDraft);
  }

  @override
  void dispose() {
    _controller.removeListener(_onDraft);
    _controller.dispose();
    super.dispose();
  }

  void _onDraft() {
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final args = (
      studentId: widget.studentId,
      communicationId: widget.communicationId,
    );
    final state = ref.watch(schoolCommunicationProvider(args));
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Fique sabendo',
        subtitle: 'Recado enviado pela escola.',
      ),
      body: state.when(
        skipLoadingOnReload: true,
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (_, _) =>
            const Center(child: Text('Não foi possível abrir a comunicação.')),
        data: (item) => ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Text(
              item.priority.toUpperCase(),
              style: TextStyle(
                fontWeight: FontWeight.bold,
                color: item.priority == 'urgente'
                    ? Colors.red
                    : Theme.of(context).colorScheme.primary,
              ),
            ),
            Text(
              item.title,
              style: Theme.of(
                context,
              ).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
            ),
            if (item.publishedAt != null)
              Text(
                DateFormat(
                  'dd/MM/yyyy HH:mm',
                ).format(item.publishedAt!.toLocal()),
              ),
            const SizedBox(height: 18),
            Text(item.content),
            if (item.attachments.isNotEmpty) ...[
              const Divider(height: 32),
              Text('Anexos', style: Theme.of(context).textTheme.titleMedium),
              ...item.attachments.map(
                (attachment) => ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.attach_file),
                  title: Text(attachment.name),
                  onTap: attachment.url.isEmpty
                      ? null
                      : () => launchUrl(
                          Uri.parse(attachment.url),
                          mode: LaunchMode.externalApplication,
                        ),
                ),
              ),
            ],
            const Divider(height: 32),
            Text('Conversa', style: Theme.of(context).textTheme.titleMedium),
            ...item.replies.map(
              (reply) => Align(
                alignment: reply.senderType == 'responsavel'
                    ? Alignment.centerRight
                    : Alignment.centerLeft,
                child: Container(
                  margin: const EdgeInsets.symmetric(vertical: 4),
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: reply.senderType == 'responsavel'
                        ? Theme.of(context).colorScheme.primaryContainer
                        : Colors.grey.shade200,
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (reply.message.isNotEmpty) Text(reply.message),
                      if (reply.imageUrl != null && reply.imageUrl!.isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(top: 8),
                          child: ClipRRect(
                            borderRadius: BorderRadius.circular(10),
                            child: Image.network(reply.imageUrl!, height: 140),
                          ),
                        ),
                      if (reply.createdAt != null)
                        Text(
                          DateFormat(
                            'dd/MM HH:mm',
                          ).format(reply.createdAt!.toLocal()),
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                    ],
                  ),
                ),
              ),
            ),
            if (item.allowReplies) ...[
              const SizedBox(height: 12),
              TextField(
                controller: _controller,
                maxLines: 3,
                decoration: const InputDecoration(
                  labelText: 'Responder à escola',
                  border: OutlineInputBorder(),
                ),
              ),
              if (_imagePath != null)
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton(
                    onPressed: () => setState(() => _imagePath = null),
                    child: const Text('Foto selecionada · remover'),
                  ),
                ),
              const SizedBox(height: 8),
              OutlinedButton.icon(
                onPressed: _sending ? null : _pick,
                icon: const Icon(Icons.image_outlined),
                label: const Text('Enviar imagem'),
              ),
              const SizedBox(height: 8),
              FilledButton.icon(
                onPressed: _canSend ? () => _send(args) : null,
                icon: _sending
                    ? const SizedBox(
                        width: 18,
                        height: 18,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: Colors.white,
                        ),
                      )
                    : const Icon(Icons.send),
                label: Text(_sending ? 'Enviando...' : 'Enviar resposta'),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Future<void> _pick() async {
    final file = await _picker.pickImage(
      source: ImageSource.gallery,
      maxWidth: 1600,
      imageQuality: 80,
    );
    if (file == null || !mounted) return;
    setState(() => _imagePath = file.path);
  }

  bool get _canSend =>
      !_sending &&
      (_controller.text.trim().isNotEmpty ||
          (_imagePath != null && _imagePath!.isNotEmpty));

  Future<void> _send(({int studentId, int communicationId}) args) async {
    if (!_canSend) return;
    final message = _controller.text.trim();
    final imagePath = _imagePath;
    _sending = true;
    setState(() {});
    try {
      await ref
          .read(schoolCommunicationRepositoryProvider)
          .reply(
            args.studentId,
            args.communicationId,
            message,
            imagePath: imagePath,
          );
      setState(() => _imagePath = null);
      _controller.clear();
      ref.invalidate(schoolCommunicationProvider(args));
      ref.invalidate(schoolCommunicationsProvider(args.studentId));
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(const SnackBar(content: Text('Resposta enviada.')));
      }
    } finally {
      _sending = false;
      if (mounted) setState(() {});
    }
  }
}
