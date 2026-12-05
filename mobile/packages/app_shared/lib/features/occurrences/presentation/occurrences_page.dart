import 'package:flutter/material.dart';

import '../../../core/widgets/family_header.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../data/occurrences_repository.dart';
import '../domain/occurrence.dart';

class OccurrencesPage extends ConsumerWidget {
  const OccurrencesPage({required this.studentId, super.key});

  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(occurrencesProvider(studentId));
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Ocorrências',
        subtitle: 'Veja os registros da escola.',
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(occurrencesProvider(studentId).future),
        child: state.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (_, _) => ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(24),
            children: [
              const Icon(Icons.cloud_off_outlined, size: 52),
              const SizedBox(height: 12),
              const Text(
                'Não foi possível carregar as ocorrências.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 16),
              FilledButton.tonal(
                onPressed: () => ref.invalidate(occurrencesProvider(studentId)),
                child: const Text('Tentar novamente'),
              ),
            ],
          ),
          data: (items) => items.isEmpty
              ? ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(24),
                  children: const [
                    Icon(Icons.fact_check_outlined, size: 52),
                    SizedBox(height: 12),
                    Text(
                      'Nenhuma ocorrência liberada para a família.',
                      textAlign: TextAlign.center,
                    ),
                  ],
                )
              : ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 10),
                  itemBuilder: (_, index) => _OccurrenceCard(
                    studentId: studentId,
                    item: items[index],
                  ),
                ),
        ),
      ),
    );
  }
}

class _OccurrenceCard extends StatelessWidget {
  const _OccurrenceCard({required this.studentId, required this.item});

  final int studentId;
  final Occurrence item;

  @override
  Widget build(BuildContext context) {
    final when = item.occurredAt == null
        ? null
        : DateFormat('dd/MM/yyyy').format(item.occurredAt!.toLocal());
    final tone = _severityColor(item.severity);
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: () => context.push(
          '/students/$studentId/occurrences/${item.id}',
        ),
        child: Ink(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFE2E8F0)),
          ),
          child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: tone.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  _severityLabel(item.severity),
                  style: TextStyle(
                    color: tone,
                    fontSize: 12,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              const Spacer(),
              if (when != null)
                Text(when, style: const TextStyle(color: Color(0xFF64748B))),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            item.title,
            style: const TextStyle(
              color: Color(0xFF111827),
              fontSize: 16,
              fontWeight: FontWeight.w800,
            ),
          ),
          if (item.category != null || item.subject != null) ...[
            const SizedBox(height: 4),
            Text(
              [item.category, item.subject].whereType<String>().join(' · '),
              style: const TextStyle(color: Color(0xFF64748B)),
            ),
          ],
          if (item.detail.trim().isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              item.detail,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: Color(0xFF111827)),
            ),
          ],
          const SizedBox(height: 10),
          const Text(
            'Ver detalhe',
            style: TextStyle(
              color: Color(0xFF1649D8),
              fontWeight: FontWeight.w700,
            ),
          ),
        ],
          ),
        ),
      ),
    );
  }
}

String _severityLabel(String severity) => switch (severity) {
  'leve' => 'Leve',
  'moderado' => 'Moderado',
  'grave' => 'Grave',
  _ => 'Ocorrência',
};

Color _severityColor(String severity) => switch (severity) {
  'grave' => const Color(0xFFDC2626),
  'moderado' => const Color(0xFFEA580C),
  'leve' => const Color(0xFF16A34A),
  _ => const Color(0xFF1649D8),
};
