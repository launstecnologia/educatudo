import 'package:flutter/material.dart';

import '../../../core/widgets/family_header.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../data/exercises_repository.dart';
import '../domain/exercise_summary.dart';

class ExercisesPage extends ConsumerWidget {
  const ExercisesPage({required this.studentId, super.key});

  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final summary = ref.watch(exerciseSummaryProvider(studentId));
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Exercícios',
        subtitle: 'Atividades para acompanhar.',
      ),
      body: summary.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (_, _) => ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const Icon(Icons.cloud_off_outlined, size: 52),
            const SizedBox(height: 12),
            const Text(
              'Não foi possível carregar os exercícios.',
              textAlign: TextAlign.center,
            ),
            const SizedBox(height: 16),
            FilledButton.tonal(
              onPressed: () =>
                  ref.invalidate(exerciseSummaryProvider(studentId)),
              child: const Text('Tentar novamente'),
            ),
          ],
        ),
        data: (data) => RefreshIndicator(
          onRefresh: () =>
              ref.refresh(exerciseSummaryProvider(studentId).future),
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              _SummaryCard(summary: data),
              const SizedBox(height: 16),
              Text(
                'Últimas atividades',
                style: Theme.of(
                  context,
                ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 8),
              if (data.latest.isEmpty)
                const Card(
                  child: Padding(
                    padding: EdgeInsets.all(24),
                    child: Text(
                      'Nenhum exercício concluído nesta turma.',
                      textAlign: TextAlign.center,
                    ),
                  ),
                )
              else
                ...data.latest.map((item) => _AttemptTile(attempt: item)),
            ],
          ),
        ),
      ),
    );
  }
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({required this.summary});

  final ExerciseSummary summary;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Row(
          children: [
            _Metric(value: '${summary.totalCompleted}', label: 'Concluídos'),
            _Metric(value: '${summary.correctCount}', label: 'Com acerto'),
            _Metric(
              value: '${summary.accuracyPercent.toStringAsFixed(0)}%',
              label: 'Aproveitamento',
            ),
          ],
        ),
      ),
    );
  }
}

class _Metric extends StatelessWidget {
  const _Metric({required this.value, required this.label});

  final String value;
  final String label;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        children: [
          Text(
            value,
            style: Theme.of(
              context,
            ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w900),
          ),
          const SizedBox(height: 4),
          Text(label, textAlign: TextAlign.center),
        ],
      ),
    );
  }
}

class _AttemptTile extends StatelessWidget {
  const _AttemptTile({required this.attempt});

  final ExerciseAttempt attempt;

  @override
  Widget build(BuildContext context) {
    final when = attempt.completedAt == null
        ? null
        : DateFormat(
            'dd/MM/yyyy HH:mm',
          ).format(attempt.completedAt!.toLocal());
    final score = attempt.score == null
        ? 'Sem pontuação'
        : 'Pontuação ${attempt.score!.toStringAsFixed(1)}';
    return Card(
      child: ListTile(
        leading: const Icon(Icons.task_alt_outlined),
        title: Text(attempt.journeyTitle),
        subtitle: Text([score, ?when].join(' · ')),
      ),
    );
  }
}
