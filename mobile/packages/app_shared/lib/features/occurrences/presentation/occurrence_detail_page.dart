import 'package:flutter/material.dart';

import '../../../core/widgets/family_header.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../data/occurrences_repository.dart';
import '../domain/occurrence.dart';

class OccurrenceDetailPage extends ConsumerWidget {
  const OccurrenceDetailPage({
    required this.studentId,
    required this.occurrenceId,
    super.key,
  });

  final int studentId;
  final int occurrenceId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(occurrencesProvider(studentId));
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Ocorrência',
        subtitle: 'Registro enviado para a família.',
      ),
      body: state.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (_, _) => const Center(
          child: Text('Não foi possível abrir a ocorrência.'),
        ),
        data: (items) {
          Occurrence? item;
          for (final current in items) {
            if (current.id == occurrenceId) {
              item = current;
              break;
            }
          }
          if (item == null) {
            return const Center(child: Text('Ocorrência não encontrada.'));
          }
          return _Detail(item: item);
        },
      ),
    );
  }
}

class _Detail extends StatelessWidget {
  const _Detail({required this.item});

  final Occurrence item;

  @override
  Widget build(BuildContext context) {
    final when = item.occurredAt == null
        ? null
        : DateFormat('dd/MM/yyyy HH:mm').format(item.occurredAt!.toLocal());
    final followUp = item.followUpAt == null
        ? null
        : DateFormat('dd/MM/yyyy').format(item.followUpAt!.toLocal());
    final tone = severityColor(item.severity);
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
      children: [
        Container(
          padding: const EdgeInsets.all(20),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: const Color(0xFFE2E8F0)),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: tone.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  severityLabel(item.severity),
                  style: TextStyle(
                    color: tone,
                    fontSize: 12,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              const SizedBox(height: 14),
              Text(
                item.title,
                style: const TextStyle(
                  color: Color(0xFF111827),
                  fontSize: 22,
                  fontWeight: FontWeight.w800,
                ),
              ),
              if (when != null) ...[
                const SizedBox(height: 6),
                Text(when, style: const TextStyle(color: Color(0xFF64748B))),
              ],
              const SizedBox(height: 18),
              if (item.detail.trim().isEmpty)
                const Text(
                  'Sem descrição.',
                  style: TextStyle(color: Color(0xFF64748B)),
                )
              else
                SelectableText(
                  item.detail,
                  style: const TextStyle(
                    color: Color(0xFF111827),
                    fontSize: 16,
                    height: 1.45,
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: 12),
        _Facts(
          rows: [
            if (item.subject != null) ('Matéria', item.subject!),
            if (item.category != null) ('Categoria', item.category!),
            if (item.status != null) ('Situação', statusLabel(item.status!)),
            if (followUp != null) ('Retorno', followUp),
          ],
        ),
      ],
    );
  }
}

class _Facts extends StatelessWidget {
  const _Facts({required this.rows});

  final List<(String, String)> rows;

  @override
  Widget build(BuildContext context) {
    if (rows.isEmpty) return const SizedBox.shrink();
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 8),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        children: [
          for (final row in rows)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 10),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: 110,
                    child: Text(
                      row.$1,
                      style: const TextStyle(color: Color(0xFF64748B)),
                    ),
                  ),
                  Expanded(
                    child: Text(
                      row.$2,
                      style: const TextStyle(
                        color: Color(0xFF111827),
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

String severityLabel(String severity) => switch (severity) {
  'leve' => 'Leve',
  'moderado' => 'Moderado',
  'grave' => 'Grave',
  _ => 'Ocorrência',
};

Color severityColor(String severity) => switch (severity) {
  'grave' => const Color(0xFFDC2626),
  'moderado' => const Color(0xFFEA580C),
  'leve' => const Color(0xFF16A34A),
  _ => const Color(0xFF1649D8),
};

String statusLabel(String status) => switch (status) {
  'aberta' => 'Aberta',
  'em_acompanhamento' => 'Em acompanhamento',
  'encerrada' => 'Encerrada',
  _ => status,
};
