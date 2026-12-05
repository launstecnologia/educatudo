import 'package:flutter/material.dart';

import '../../../core/widgets/family_header.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../data/school_communication_repository.dart';
import '../domain/school_communication.dart';
import 'school_talk_panel.dart';

class SchoolCommunicationsPage extends ConsumerStatefulWidget {
  const SchoolCommunicationsPage({required this.studentId, super.key});
  final int studentId;

  @override
  ConsumerState<SchoolCommunicationsPage> createState() =>
      _SchoolCommunicationsPageState();
}

class _SchoolCommunicationsPageState
    extends ConsumerState<SchoolCommunicationsPage> {
  int _tab = 0;

  @override
  void initState() {
    super.initState();
    Future.microtask(() {
      if (mounted) {
        ref.invalidate(schoolCommunicationsProvider(widget.studentId));
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final studentId = widget.studentId;
    final state = ref.watch(schoolCommunicationsProvider(studentId));
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Comunicação',
        subtitle: 'Fique sabendo e fale com a escola.',
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
            child: Container(
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(
                color: const Color(0xFFE7EDF6),
                borderRadius: BorderRadius.circular(16),
              ),
              child: Row(
                children: [
                  _TabButton(
                    label: 'Fique sabendo',
                    selected: _tab == 0,
                    onTap: () => setState(() => _tab = 0),
                  ),
                  _TabButton(
                    label: 'Fale com a Escola',
                    selected: _tab == 1,
                    onTap: () => setState(() => _tab = 1),
                  ),
                ],
              ),
            ),
          ),
          Expanded(
            child: _tab == 0
                ? _Notices(studentId: studentId, state: state)
                : SchoolTalkPanel(studentId: studentId),
          ),
        ],
      ),
    );
  }
}

class _TabButton extends StatelessWidget {
  const _TabButton({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Material(
        color: selected ? const Color(0xFF1649D8) : Colors.transparent,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 6),
            child: Text(
              label,
              textAlign: TextAlign.center,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: selected ? Colors.white : const Color(0xFF64748B),
                fontWeight: FontWeight.w800,
                fontSize: 13,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Notices extends ConsumerWidget {
  const _Notices({required this.studentId, required this.state});

  final int studentId;
  final AsyncValue<List<SchoolCommunication>> state;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return RefreshIndicator(
        onRefresh: () =>
            ref.refresh(schoolCommunicationsProvider(studentId).future),
        child: state.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (_, _) => ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(24),
            children: [
              const Icon(Icons.cloud_off_outlined, size: 52),
              const Text(
                'Não foi possível carregar as comunicações.',
                textAlign: TextAlign.center,
              ),
              FilledButton.tonal(
                onPressed: () =>
                    ref.invalidate(schoolCommunicationsProvider(studentId)),
                child: const Text('Tentar novamente'),
              ),
            ],
          ),
          data: (items) => items.isEmpty
              ? ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(24),
                  children: const [
                    Icon(Icons.mark_email_read_outlined, size: 52),
                    Text(
                      'Nenhuma comunicação da escola.',
                      textAlign: TextAlign.center,
                    ),
                  ],
                )
              : ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(16),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 8),
                  itemBuilder: (_, index) {
                    final item = items[index];
                    final color = item.priority == 'urgente'
                        ? Colors.red
                        : item.priority == 'importante'
                        ? Colors.orange
                        : Theme.of(context).colorScheme.primary;
                    return Card(
                      child: ListTile(
                        onTap: () => context.push(
                          '/students/$studentId/school-communications/${item.id}',
                        ),
                        leading: Icon(
                          item.isRead
                              ? Icons.drafts_outlined
                              : Icons.mark_email_unread_outlined,
                          color: color,
                          size: 30,
                        ),
                        title: Text(
                          item.title,
                          style: TextStyle(
                            fontWeight: item.isRead
                                ? FontWeight.w600
                                : FontWeight.w800,
                          ),
                        ),
                        subtitle: Text(
                          '${item.priority.toUpperCase()}${item.publishedAt == null ? '' : ' · ${DateFormat('dd/MM HH:mm').format(item.publishedAt!.toLocal())}'}\n${item.content}',
                          maxLines: 3,
                          overflow: TextOverflow.ellipsis,
                        ),
                        isThreeLine: true,
                        trailing: const Icon(Icons.chevron_right),
                      ),
                    );
                  },
                ),
        ),
    );
  }
}
