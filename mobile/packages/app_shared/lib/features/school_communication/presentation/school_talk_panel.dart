import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';

import '../data/school_communication_repository.dart';
import '../domain/school_communication.dart';

class SchoolTalkPanel extends ConsumerStatefulWidget {
  const SchoolTalkPanel({required this.studentId, super.key});

  final int studentId;

  @override
  ConsumerState<SchoolTalkPanel> createState() => _SchoolTalkPanelState();
}

class _SchoolTalkPanelState extends ConsumerState<SchoolTalkPanel> {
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
    final messages = ref.watch(schoolMessagesProvider(widget.studentId));
    return Column(
      children: [
        Expanded(
          child: messages.when(
            skipLoadingOnReload: true,
            loading: () => const Center(child: CircularProgressIndicator()),
            error: (_, _) => ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(24),
              children: [
                const Icon(Icons.cloud_off_outlined, size: 52),
                const SizedBox(height: 8),
                const Text(
                  'Não foi possível abrir a conversa com a escola.',
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 12),
                FilledButton.tonal(
                  onPressed: () =>
                      ref.invalidate(schoolMessagesProvider(widget.studentId)),
                  child: const Text('Tentar novamente'),
                ),
              ],
            ),
            data: (items) => items.isEmpty
                ? ListView(
                    physics: const AlwaysScrollableScrollPhysics(),
                    padding: const EdgeInsets.all(24),
                    children: const [
                      Icon(Icons.forum_outlined, size: 52),
                      SizedBox(height: 8),
                      Text(
                        'Escreva para a escola. A mensagem aparece no painel da escola.',
                        textAlign: TextAlign.center,
                      ),
                    ],
                  )
                : ListView(
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                    children: [
                      for (final item in items) _Bubble(message: item),
                    ],
                  ),
          ),
        ),
        SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
            child: Column(
              children: [
                if (_imagePath != null)
                  Align(
                    alignment: Alignment.centerLeft,
                    child: TextButton.icon(
                      onPressed: () => setState(() => _imagePath = null),
                      icon: const Icon(Icons.image_outlined),
                      label: const Text('Foto selecionada · remover'),
                    ),
                  ),
                Row(
                  children: [
                    IconButton(
                      onPressed: _sending ? null : _pick,
                      icon: const Icon(Icons.image_outlined),
                    ),
                    Expanded(
                      child: TextField(
                        controller: _controller,
                        minLines: 1,
                        maxLines: 4,
                        decoration: const InputDecoration(
                          hintText: 'Fale com a escola',
                          border: OutlineInputBorder(),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    IconButton.filled(
                      onPressed: _canSend ? _send : null,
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
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ],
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

  Future<void> _send() async {
    if (!_canSend) return;
    final message = _controller.text.trim();
    final imagePath = _imagePath;
    _sending = true;
    setState(() {});
    try {
      await ref
          .read(schoolCommunicationRepositoryProvider)
          .sendMessage(widget.studentId, message, imagePath: imagePath);
      _controller.clear();
      setState(() => _imagePath = null);
      ref.invalidate(schoolMessagesProvider(widget.studentId));
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Não foi possível enviar a mensagem.')),
        );
      }
    } finally {
      _sending = false;
      if (mounted) setState(() {});
    }
  }
}

class _Bubble extends StatelessWidget {
  const _Bubble({required this.message});

  final FamilyMessage message;

  @override
  Widget build(BuildContext context) {
    final mine = message.senderType == 'responsavel';
    return Align(
      alignment: mine ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        margin: const EdgeInsets.only(bottom: 8),
        padding: const EdgeInsets.all(12),
        constraints: const BoxConstraints(maxWidth: 280),
        decoration: BoxDecoration(
          color: mine ? const Color(0xFF1649D8) : Colors.white,
          borderRadius: BorderRadius.circular(16),
          border: mine ? null : Border.all(color: const Color(0xFFE2E8F0)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (message.message.isNotEmpty)
              Text(
                message.message,
                style: TextStyle(color: mine ? Colors.white : const Color(0xFF111827)),
              ),
            if (message.imageUrl != null && message.imageUrl!.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(10),
                  child: Image.network(message.imageUrl!, height: 140, fit: BoxFit.cover),
                ),
              ),
            if (message.createdAt != null)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  DateFormat('dd/MM HH:mm').format(message.createdAt!.toLocal()),
                  style: TextStyle(
                    fontSize: 11,
                    color: mine ? Colors.white70 : const Color(0xFF64748B),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
