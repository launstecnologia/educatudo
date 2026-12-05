import 'package:flutter/material.dart';

import '../../../core/widgets/family_header.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import '../../students/presentation/selected_student_controller.dart';
import '../data/attendance_repository.dart';
import '../domain/access_event.dart';
import '../domain/subject_absence.dart';

class AttendancePage extends ConsumerStatefulWidget {
  const AttendancePage({required this.studentId, super.key});
  final int studentId;

  @override
  ConsumerState<AttendancePage> createState() => _AttendancePageState();
}

class _AttendancePageState extends ConsumerState<AttendancePage> {
  int _tab = 0;

  @override
  Widget build(BuildContext context) {
    final studentId = widget.studentId;
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Entrada e saída',
        subtitle: 'Veja os registros de presença e as faltas.',
      ),
      body: Column(
        children: [
          _Tabs(index: _tab, onChanged: (index) => setState(() => _tab = index)),
          Expanded(
            child: _tab == 0
                ? _AccessTab(studentId: studentId)
                : _AbsencesTab(studentId: studentId),
          ),
        ],
      ),
    );
  }
}

class _Tabs extends StatelessWidget {
  const _Tabs({required this.index, required this.onChanged});

  final int index;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
      child: Container(
        padding: const EdgeInsets.all(4),
        decoration: BoxDecoration(
          color: const Color(0xFFE7EDF6),
          borderRadius: BorderRadius.circular(16),
        ),
        child: Row(
          children: [
            _Pill(
              selected: index == 0,
              icon: Icons.login,
              label: 'Entrada e saída',
              onTap: () => onChanged(0),
            ),
            _Pill(
              selected: index == 1,
              icon: Icons.event_busy_outlined,
              label: 'Faltas',
              onTap: () => onChanged(1),
            ),
          ],
        ),
      ),
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({
    required this.selected,
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final bool selected;
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = selected ? Colors.white : const Color(0xFF64748B);
    return Expanded(
      child: Material(
        color: selected ? const Color(0xFF1649D8) : Colors.transparent,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Icon(icon, size: 16, color: color),
                const SizedBox(width: 6),
                Flexible(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: color,
                      fontWeight: FontWeight.w800,
                      fontSize: 13,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _AccessTab extends ConsumerWidget {
  const _AccessTab({required this.studentId});

  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final student = ref.watch(selectedStudentProvider);
    final state = ref.watch(accessHistoryProvider(studentId));
    return RefreshIndicator(
      onRefresh: () => ref.refresh(accessHistoryProvider(studentId).future),
        child: state.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (_, _) => ListView(
            padding: const EdgeInsets.all(24),
            children: [
              const Icon(Icons.cloud_off_outlined, size: 52),
              const Text(
                'Não foi possível carregar os registros.',
                textAlign: TextAlign.center,
              ),
              FilledButton.tonal(
                onPressed: () =>
                    ref.invalidate(accessHistoryProvider(studentId)),
                child: const Text('Tentar novamente'),
              ),
            ],
          ),
          data: (history) => ListView(
            padding: const EdgeInsets.all(16),
            children: [
              _StatusCard(
                studentName: student?.name ?? 'Aluno',
                status: history.status,
              ),
              const SizedBox(height: 20),
              Text(
                'Histórico',
                style: Theme.of(
                  context,
                ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 10),
              if (history.events.isEmpty)
                const Card(
                  child: Padding(
                    padding: EdgeInsets.all(24),
                    child: Text(
                      'Nenhuma entrada ou saída registrada.',
                      textAlign: TextAlign.center,
                    ),
                  ),
                )
              else
                ..._groups(context, history.events),
            ],
          ),
        ),
    );
  }

  List<Widget> _groups(BuildContext context, List<AccessEvent> events) {
    final out = <Widget>[], format = DateFormat('dd/MM/yyyy');
    String? day;
    for (final event in events) {
      final key = format.format(event.eventAt.toLocal());
      if (day != key) {
        day = key;
        out.add(
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 16, 4, 8),
            child: Text(
              _dayLabel(event.eventAt),
              style: Theme.of(
                context,
              ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold),
            ),
          ),
        );
      }
      out.add(_EventTile(event: event));
    }
    return out;
  }

  String _dayLabel(DateTime value) {
    final local = value.toLocal(), now = DateTime.now();
    if (local.year == now.year &&
        local.month == now.month &&
        local.day == now.day) {
      return 'Hoje';
    }
    return DateFormat('dd/MM/yyyy').format(local);
  }
}

class _AbsencesTab extends ConsumerWidget {
  const _AbsencesTab({required this.studentId});

  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final absences = ref.watch(absencesProvider(studentId));
    return absences.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (_, _) => ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(24),
        children: [
          const Icon(Icons.cloud_off_outlined, size: 52),
          const SizedBox(height: 12),
          const Text(
            'Não foi possível carregar as faltas.',
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: 12),
          FilledButton.tonal(
            onPressed: () => ref.invalidate(absencesProvider(studentId)),
            child: const Text('Tentar novamente'),
          ),
        ],
      ),
      data: (items) => RefreshIndicator(
        onRefresh: () => ref.refresh(absencesProvider(studentId).future),
        child: items.isEmpty
            ? ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(16),
                children: const [
                  Card(
                    child: Padding(
                      padding: EdgeInsets.all(24),
                      child: Text(
                        'Nenhuma falta lançada para este aluno.',
                        textAlign: TextAlign.center,
                      ),
                    ),
                  ),
                ],
              )
            : ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                children: [
                  for (final item in items) _AbsenceCard(item: item),
                ],
              ),
      ),
    );
  }
}

class _AbsenceCard extends StatelessWidget {
  const _AbsenceCard({required this.item});

  final SubjectAbsence item;

  @override
  Widget build(BuildContext context) {
    final fullName = item.subjectName.trim();
    final showName =
        fullName.isNotEmpty && fullName.toLowerCase() != item.subject.toLowerCase();
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.menu_book_outlined, color: Color(0xFFDC2626)),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      item.subject,
                      style: const TextStyle(
                        color: Color(0xFF111827),
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    if (showName)
                      Text(
                        fullName,
                        style: const TextStyle(
                          color: Color(0xFF64748B),
                          fontSize: 12,
                        ),
                      ),
                  ],
                ),
              ),
              Text(
                _faltas(item.absences),
                style: const TextStyle(
                  color: Color(0xFFDC2626),
                  fontWeight: FontWeight.w800,
                ),
              ),
            ],
          ),
          if (item.periods.isNotEmpty) ...[
            const SizedBox(height: 8),
            for (final period in item.periods)
              Material(
                color: Colors.transparent,
                child: InkWell(
                  borderRadius: BorderRadius.circular(12),
                  onTap: () => _openPeriodDays(
                    context,
                    subjectName: fullName.isNotEmpty ? fullName : item.subject,
                    period: period,
                  ),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                            _periodLine(period),
                            style: const TextStyle(
                              color: Color(0xFF475569),
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Text(
                          _faltas(period.absences),
                          style: const TextStyle(
                            color: Color(0xFF111827),
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        const SizedBox(width: 4),
                        const Icon(
                          Icons.chevron_right,
                          size: 18,
                          color: Color(0xFF94A3B8),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
          ],
        ],
      ),
    );
  }

  String _periodLine(AbsencePeriod period) {
    final year = period.schoolYear > 0 ? '${period.schoolYear} · ' : '';
    return '$year${period.label}';
  }
}

Future<void> _openPeriodDays(
  BuildContext context, {
  required String subjectName,
  required AbsencePeriod period,
}) {
  final year = period.schoolYear > 0 ? '${period.schoolYear} · ' : '';
  final title = '$year${period.label}';
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
    ),
    builder: (context) {
      final days = period.days;
      return SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 10, 20, 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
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
                subjectName,
                style: const TextStyle(
                  color: Color(0xFF111827),
                  fontWeight: FontWeight.w800,
                  fontSize: 18,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                '$title · ${_faltas(period.absences)}',
                style: const TextStyle(
                  color: Color(0xFF64748B),
                  fontWeight: FontWeight.w600,
                ),
              ),
              if (period.note != null) ...[
                const SizedBox(height: 8),
                Text(
                  period.note!,
                  style: const TextStyle(color: Color(0xFF475569)),
                ),
              ],
              const SizedBox(height: 16),
              if (days.isEmpty)
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: const Color(0xFFF8FAFC),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: const Color(0xFFE2E8F0)),
                  ),
                  child: Text(
                    'A escola lançou ${_faltas(period.absences)} neste período, '
                    'sem detalhar os dias no diário.',
                    style: const TextStyle(color: Color(0xFF475569)),
                  ),
                )
              else
                ConstrainedBox(
                  constraints: BoxConstraints(
                    maxHeight: MediaQuery.sizeOf(context).height * 0.5,
                  ),
                  child: ListView.separated(
                    shrinkWrap: true,
                    itemCount: days.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 8),
                    itemBuilder: (_, index) {
                      final day = days[index];
                      return Container(
                        padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
                        decoration: BoxDecoration(
                          color: const Color(0xFFF8FAFC),
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: const Color(0xFFE2E8F0)),
                        ),
                        child: Row(
                          children: [
                            Container(
                              width: 36,
                              height: 36,
                              decoration: BoxDecoration(
                                color: const Color(0xFFFEE2E2),
                                borderRadius: BorderRadius.circular(10),
                              ),
                              child: const Icon(
                                Icons.event_busy_outlined,
                                size: 18,
                                color: Color(0xFFDC2626),
                              ),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    DateFormat('dd/MM/yyyy').format(day.date),
                                    style: const TextStyle(
                                      color: Color(0xFF111827),
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                  const SizedBox(height: 2),
                                  Text(
                                    _situationLabel(day.situation),
                                    style: const TextStyle(
                                      color: Color(0xFF64748B),
                                      fontSize: 12,
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                  if (day.note != null)
                                    Text(
                                      day.note!,
                                      style: const TextStyle(
                                        color: Color(0xFF475569),
                                        fontSize: 12,
                                      ),
                                    ),
                                ],
                              ),
                            ),
                          ],
                        ),
                      );
                    },
                  ),
                ),
            ],
          ),
        ),
      );
    },
  );
}

String _situationLabel(String situation) {
  switch (situation) {
    case 'falta_justificada':
      return 'Falta justificada';
    case 'atraso':
      return 'Atraso';
    case 'saida_antecipada':
      return 'Saída antecipada';
    default:
      return 'Falta';
  }
}

String _faltas(double value) {
  final whole = value == value.roundToDouble();
  final text = whole
      ? value.toInt().toString()
      : value.toStringAsFixed(1).replaceAll('.', ',');
  return '$text ${value == 1 ? 'falta' : 'faltas'}';
}

class _StatusCard extends StatelessWidget {
  const _StatusCard({required this.studentName, required this.status});
  final String studentName;
  final AccessStatus? status;
  @override
  Widget build(BuildContext context) {
    final inside = status?.isAtSchool == true;
    return Container(
      padding: const EdgeInsets.all(22),
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: inside
              ? [const Color(0xFF0F9D58), const Color(0xFF34C759)]
              : [const Color(0xFF334155), const Color(0xFF64748B)],
        ),
        borderRadius: BorderRadius.circular(24),
      ),
      child: Row(
        children: [
          CircleAvatar(
            radius: 30,
            backgroundColor: Colors.white24,
            child: Icon(
              inside ? Icons.school : Icons.home_outlined,
              color: Colors.white,
              size: 32,
            ),
          ),
          const SizedBox(width: 16),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  studentName,
                  style: const TextStyle(
                    color: Colors.white,
                    fontWeight: FontWeight.w800,
                    fontSize: 18,
                  ),
                ),
                Text(
                  status == null
                      ? 'Sem registros'
                      : inside
                      ? 'Na escola'
                      : 'Fora da escola',
                  style: const TextStyle(
                    color: Colors.white,
                    fontWeight: FontWeight.w800,
                    fontSize: 26,
                  ),
                ),
                if (status?.at != null)
                  Text(
                    'Último registro às ${DateFormat('HH:mm').format(status!.at!.toLocal())}',
                    style: const TextStyle(color: Colors.white70),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _EventTile extends StatelessWidget {
  const _EventTile({required this.event});
  final AccessEvent event;
  @override
  Widget build(BuildContext context) {
    final entry = event.kind == 'entrada';
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        leading: CircleAvatar(
          backgroundColor: entry
              ? const Color(0xFFDCFCE7)
              : const Color(0xFFFEE2E2),
          child: Icon(
            entry ? Icons.login : Icons.logout,
            color: entry ? Colors.green : Colors.red,
          ),
        ),
        title: Text(
          entry ? 'Entrada' : 'Saída',
          style: const TextStyle(fontWeight: FontWeight.w800),
        ),
        subtitle: Text(
          event.notified ? 'Responsáveis notificados' : 'Notificação pendente',
        ),
        trailing: Text(
          DateFormat('HH:mm').format(event.eventAt.toLocal()),
          style: Theme.of(
            context,
          ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
        ),
      ),
    );
  }
}
