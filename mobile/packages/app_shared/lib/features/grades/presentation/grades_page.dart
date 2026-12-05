import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../report_card/data/report_card_repository.dart';
import '../../report_card/domain/report_card.dart';
import '../data/grades_repository.dart';
import '../domain/grade_board.dart';
import '../domain/subject_performance.dart';

class GradesPage extends ConsumerStatefulWidget {
  const GradesPage({required this.studentId, super.key});

  final int studentId;

  @override
  ConsumerState<GradesPage> createState() => _GradesPageState();
}

class _GradesPageState extends ConsumerState<GradesPage> {
  int _tab = 0;

  @override
  Widget build(BuildContext context) {
    final board = ref.watch(gradeBoardProvider(widget.studentId));
    final summary = board.maybeWhen(
      data: _summary,
      orElse: () => (average: null, delta: null),
    );
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      body: Column(
        children: [
          _Header(
            average: summary.average,
            delta: summary.delta,
            onBack: () {
              if (context.canPop()) {
                context.pop();
              } else {
                context.go('/home');
              }
            },
          ),
          _Tabs(
            index: _tab,
            onChanged: (index) => setState(() => _tab = index),
          ),
          Expanded(
            child: switch (_tab) {
              0 => _NotasTab(studentId: widget.studentId),
              1 => _BoletimTab(studentId: widget.studentId),
              _ => _DesempenhoTab(studentId: widget.studentId),
            },
          ),
        ],
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({
    required this.average,
    required this.delta,
    required this.onBack,
  });

  final double? average;
  final double? delta;
  final VoidCallback onBack;

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.paddingOf(context).top;
    return Stack(
      children: [
        Column(
          children: [
            SizedBox(
              height: top + 132,
              width: double.infinity,
              child: DecoratedBox(
                decoration: const BoxDecoration(
                  image: DecorationImage(
                    image: AssetImage('assets/images/home_header_ondas.jpg'),
                    fit: BoxFit.cover,
                    alignment: Alignment.bottomCenter,
                  ),
                ),
                child: Padding(
                  padding: EdgeInsets.fromLTRB(8, top + 4, 20, 28),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      IconButton(
                        onPressed: onBack,
                        icon: const Icon(Icons.arrow_back, color: Colors.white),
                      ),
                      const Expanded(
                        child: Padding(
                          padding: EdgeInsets.only(top: 8),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                'Notas e Provas',
                                style: TextStyle(
                                  color: Colors.white,
                                  fontSize: 24,
                                  fontWeight: FontWeight.w800,
                                ),
                              ),
                              SizedBox(height: 4),
                              Text(
                                'Acompanhe suas notas, avaliações e desempenho.',
                                style: TextStyle(color: Colors.white),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
            SizedBox(height: average == null ? 8 : 52),
          ],
        ),
        if (average != null)
          Positioned(
            left: 16,
            right: 16,
            bottom: 0,
            child: _AverageCard(average: average!, delta: delta),
          ),
      ],
    );
  }
}

class _AverageCard extends StatelessWidget {
  const _AverageCard({required this.average, required this.delta});

  final double average;
  final double? delta;

  @override
  Widget build(BuildContext context) {
    final positive = (delta ?? 0) >= 0;
    final tone = positive ? const Color(0xFF16A34A) : const Color(0xFFDC2626);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(22),
        boxShadow: const [
          BoxShadow(
            color: Color(0x140F172A),
            blurRadius: 18,
            offset: Offset(0, 8),
          ),
        ],
      ),
      child: Row(
        children: [
          Container(
            width: 52,
            height: 52,
            decoration: const BoxDecoration(
              color: Color(0xFFE8F0FF),
              shape: BoxShape.circle,
            ),
            child: const Icon(Icons.school, color: Color(0xFF1649D8)),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Média do período',
                  style: TextStyle(color: Color(0xFF64748B)),
                ),
                Text(
                  _formatNumber(average),
                  style: const TextStyle(
                    color: Color(0xFF111827),
                    fontSize: 30,
                    fontWeight: FontWeight.w800,
                    height: 1.1,
                  ),
                ),
              ],
            ),
          ),
          if (delta != null) ...[
            Container(width: 1, height: 46, color: const Color(0xFFE2E8F0)),
            const SizedBox(width: 12),
            Flexible(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        positive ? Icons.trending_up : Icons.trending_down,
                        color: tone,
                        size: 18,
                      ),
                      const SizedBox(width: 4),
                      Text(
                        _signed(delta!),
                        style: TextStyle(
                          color: tone,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ],
                  ),
                  const Text(
                    'em relação ao período anterior',
                    style: TextStyle(color: Color(0xFF64748B), fontSize: 12),
                  ),
                ],
              ),
            ),
          ],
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
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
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
              icon: Icons.bar_chart,
              label: 'Notas',
              onTap: () => onChanged(0),
            ),
            _Pill(
              selected: index == 1,
              icon: Icons.menu_book_outlined,
              label: 'Boletim',
              onTap: () => onChanged(1),
            ),
            _Pill(
              selected: index == 2,
              icon: Icons.show_chart,
              label: 'Desempenho',
              onTap: () => onChanged(2),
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
            padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 4),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(icon, size: 16, color: color),
                const SizedBox(height: 2),
                Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    color: color,
                    fontWeight: FontWeight.w800,
                    fontSize: 12,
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

class _NotasTab extends ConsumerWidget {
  const _NotasTab({required this.studentId});

  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final board = ref.watch(gradeBoardProvider(studentId));
    return board.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (_, _) => _Message(
        icon: Icons.cloud_off_outlined,
        text: 'Não foi possível carregar as notas.',
        onRetry: () => ref.invalidate(gradeBoardProvider(studentId)),
      ),
      data: (data) {
        final periods = _orderedPeriods(data.periods);
        return RefreshIndicator(
          onRefresh: () => ref.refresh(gradeBoardProvider(studentId).future),
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
            children: [
              if (periods.isEmpty)
                const _EmptyCard(
                  text:
                      'A escola ainda não liberou o demonstrativo de notas para a família.',
                )
              else
                for (var index = 0; index < periods.length; index++)
                  _SheetCard(
                    sheet: _sheetFromPeriod(periods[index]),
                    initiallyExpanded: index == 0,
                    onSubject: (subject) => context.push(
                      '/students/$studentId/performance?subject=${Uri.encodeQueryComponent(subject)}',
                    ),
                  ),
            ],
          ),
        );
      },
    );
  }
}

class _DesempenhoTab extends ConsumerWidget {
  const _DesempenhoTab({required this.studentId});

  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final remote = ref.watch(subjectPerformanceProvider(studentId));
    final board = ref.watch(gradeBoardProvider(studentId));
    final series = remote.maybeWhen(
      data: (items) => items,
      orElse: () => board.maybeWhen(
        data: performanceFromBoard,
        orElse: () => const <SubjectPerformance>[],
      ),
    );
    final subjects = [...series]
      ..sort(
        (a, b) => a.subjectName.toLowerCase().compareTo(
          b.subjectName.toLowerCase(),
        ),
      );
    final loading = subjects.isEmpty && (remote.isLoading || board.isLoading);
    final failed = subjects.isEmpty && remote.hasError && board.hasError;
    if (loading) return const Center(child: CircularProgressIndicator());
    if (failed) {
      return _Message(
        icon: Icons.cloud_off_outlined,
        text: 'Não foi possível carregar o desempenho.',
        onRetry: () {
          ref.invalidate(subjectPerformanceProvider(studentId));
          ref.invalidate(gradeBoardProvider(studentId));
        },
      );
    }
    return RefreshIndicator(
      onRefresh: () {
        final performance = ref
            .refresh(subjectPerformanceProvider(studentId).future)
            .then<void>((_) {}, onError: (_, _) {});
        final board = ref.refresh(gradeBoardProvider(studentId).future);
        return Future.wait([performance, board]);
      },
      child: subjects.isEmpty
          ? ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(16),
              children: const [
                _EmptyCard(
                  text:
                      'Ainda não há média das disciplinas nos trimestres.',
                ),
              ],
            )
          : ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
              children: [
                for (final item in subjects)
                  _SubjectCard(
                    item: item,
                    onTap: () => context.push(
                      '/students/$studentId/performance?subject=${Uri.encodeQueryComponent(item.subject)}',
                    ),
                  ),
              ],
            ),
    );
  }
}

class _SubjectCard extends StatelessWidget {
  const _SubjectCard({required this.item, required this.onTap});

  final SubjectPerformance item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final mark = _subjectMark(item.subjectName);
    final points = item.points;
    final latest = points.isEmpty ? null : points.last.average;
    final previous = points.length < 2 ? null : points[points.length - 2].average;
    final delta = latest != null && previous != null ? latest - previous : null;
    final positive = (delta ?? 0) >= 0;
    final tone = positive ? const Color(0xFF16A34A) : const Color(0xFFDC2626);
    final fullName = item.subjectName.trim();
    final showName = fullName.isNotEmpty &&
        fullName.toLowerCase() != item.subject.toLowerCase();
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        child: InkWell(
          borderRadius: BorderRadius.circular(18),
          onTap: onTap,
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
                    color: mark.color.withValues(alpha: 0.12),
                    shape: BoxShape.circle,
                  ),
                  child: Icon(mark.icon, color: mark.color, size: 20),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        item.subject,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          color: Color(0xFF111827),
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      if (showName)
                        Text(
                          fullName,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            color: Color(0xFF64748B),
                            fontSize: 12,
                          ),
                        ),
                    ],
                  ),
                ),
                if (latest != null) ...[
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text(
                        _formatNumber(latest),
                        style: const TextStyle(
                          color: Color(0xFF111827),
                          fontWeight: FontWeight.w800,
                          fontSize: 16,
                        ),
                      ),
                      if (delta != null)
                        Text(
                          _signed(delta),
                          style: TextStyle(
                            color: tone,
                            fontWeight: FontWeight.w700,
                            fontSize: 12,
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(width: 4),
                ],
                const Icon(Icons.chevron_right, color: Color(0xFF94A3B8)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _BoletimTab extends ConsumerWidget {
  const _BoletimTab({required this.studentId});

  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cards = ref.watch(reportCardsProvider(studentId));
    return cards.when(
      loading: () => const Center(child: CircularProgressIndicator()),
      error: (_, _) => _Message(
        icon: Icons.cloud_off_outlined,
        text: 'Não foi possível carregar o boletim.',
        onRetry: () => ref.invalidate(reportCardsProvider(studentId)),
      ),
      data: (items) => RefreshIndicator(
        onRefresh: () => ref.refresh(reportCardsProvider(studentId).future),
        child: items.isEmpty
            ? ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(16),
                children: const [
                  _EmptyCard(text: 'Nenhum boletim disponível.'),
                ],
              )
            : ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
                children: [
                  for (var index = 0; index < items.length; index++)
                    _SheetCard(
                      sheet: _sheetFromReport(items[index]),
                      initiallyExpanded: index == 0,
                    ),
                ],
              ),
      ),
    );
  }
}

class _SheetCard extends StatefulWidget {
  const _SheetCard({
    required this.sheet,
    required this.initiallyExpanded,
    this.onSubject,
  });

  final _Sheet sheet;
  final bool initiallyExpanded;
  final ValueChanged<String>? onSubject;

  @override
  State<_SheetCard> createState() => _SheetCardState();
}

class _SheetCardState extends State<_SheetCard> {
  late bool _expanded = widget.initiallyExpanded;

  @override
  Widget build(BuildContext context) {
    final sheet = widget.sheet;
    final labels = [
      for (final column in sheet.columns) _columnLabel(column),
    ];
    final wide = sheet.columns.length > 2;
    const subjectWidth = 88.0;
    const rowHeight = 48.0;
    const headerHeight = 46.0;

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Column(
        children: [
          InkWell(
            borderRadius: BorderRadius.circular(18),
            onTap: () => setState(() => _expanded = !_expanded),
            child: Padding(
              padding: const EdgeInsets.fromLTRB(14, 12, 10, 12),
              child: Row(
                children: [
                  Container(
                    width: 34,
                    height: 34,
                    decoration: BoxDecoration(
                      color: const Color(0xFFE8F0FF),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(
                      Icons.calendar_month_outlined,
                      size: 18,
                      color: Color(0xFF1649D8),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          sheet.title,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            color: Color(0xFF111827),
                            fontWeight: FontWeight.w800,
                            fontSize: 15,
                          ),
                        ),
                        if (sheet.badge != null) ...[
                          const SizedBox(height: 2),
                          Text(
                            sheet.badge!,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              color: Color(0xFF64748B),
                              fontWeight: FontWeight.w600,
                              fontSize: 12,
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                  if (sheet.average != null) ...[
                    const SizedBox(width: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 6,
                      ),
                      decoration: BoxDecoration(
                        color: const Color(0xFFE8F0FF),
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: Text(
                        _formatNumber(sheet.average!),
                        style: const TextStyle(
                          color: Color(0xFF1649D8),
                          fontWeight: FontWeight.w800,
                          fontSize: 12,
                        ),
                      ),
                    ),
                  ],
                  Icon(
                    _expanded ? Icons.expand_less : Icons.expand_more,
                    color: const Color(0xFF64748B),
                  ),
                ],
              ),
            ),
          ),
          if (_expanded && sheet.rows.isNotEmpty) ...[
            const Divider(height: 1, color: Color(0xFFE2E8F0)),
            Padding(
              padding: const EdgeInsets.fromLTRB(10, 6, 10, 4),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: subjectWidth,
                    child: Column(
                      children: [
                        const SizedBox(
                          height: headerHeight,
                          child: Align(
                            alignment: Alignment.centerLeft,
                            child: Text(
                              'Matéria',
                              style: TextStyle(
                                color: Color(0xFF64748B),
                                fontWeight: FontWeight.w700,
                                fontSize: 11,
                              ),
                            ),
                          ),
                        ),
                        for (final row in sheet.rows)
                          _SubjectCell(
                            name: row.subject,
                            iconName: row.subjectName ?? row.subject,
                            height: rowHeight,
                            compact: true,
                            onTap: widget.onSubject == null
                                ? null
                                : () => widget.onSubject!(row.subject),
                          ),
                      ],
                    ),
                  ),
                  Expanded(
                    child: SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          SizedBox(
                            height: headerHeight,
                            child: Row(
                              children: [
                                for (final label in labels)
                                  _HeaderCell(label: label),
                              ],
                            ),
                          ),
                          for (final row in sheet.rows)
                            SizedBox(
                              height: rowHeight,
                              child: Row(
                                children: [
                                  for (var i = 0; i < row.values.length; i++)
                                    _ValueCell(
                                      text: row.values[i],
                                      absence: i < labels.length &&
                                          labels[i].isAbsence,
                                    ),
                                ],
                              ),
                            ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
            if (wide)
              const Padding(
                padding: EdgeInsets.fromLTRB(12, 0, 12, 10),
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: Text(
                    'Deslize para ver mais períodos',
                    style: TextStyle(color: Color(0xFF94A3B8), fontSize: 11),
                  ),
                ),
              ),
          ],
        ],
      ),
    );
  }
}

class _SubjectCell extends StatelessWidget {
  const _SubjectCell({
    required this.name,
    required this.iconName,
    this.height = 48,
    this.compact = false,
    this.onTap,
  });

  final String name;
  final String iconName;
  final double height;
  final bool compact;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final mark = _subjectMark(iconName);
    return SizedBox(
      height: height,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(8),
        child: Padding(
          padding: const EdgeInsets.only(right: 8),
          child: Row(
            children: [
              Container(
                width: 26,
                height: 26,
                decoration: BoxDecoration(
                  color: mark.color.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Icon(mark.icon, size: 14, color: mark.color),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  name,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    color: const Color(0xFF111827),
                    fontWeight: FontWeight.w700,
                    fontSize: compact ? 12 : 12.5,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _HeaderCell extends StatelessWidget {
  const _HeaderCell({required this.label});

  final _ColumnLabel label;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: label.isAbsence ? 52 : 56,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(
            label.primary,
            textAlign: TextAlign.center,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              color: label.isAbsence
                  ? const Color(0xFF94A3B8)
                  : const Color(0xFF475569),
              fontWeight: FontWeight.w800,
              fontSize: 11,
            ),
          ),
          if (label.secondary != null)
            Text(
              label.secondary!,
              textAlign: TextAlign.center,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                color: Color(0xFF94A3B8),
                fontWeight: FontWeight.w600,
                fontSize: 10,
              ),
            ),
        ],
      ),
    );
  }
}

class _ValueCell extends StatelessWidget {
  const _ValueCell({required this.text, this.absence = false});

  final String text;
  final bool absence;

  @override
  Widget build(BuildContext context) {
    final empty = text.trim().isEmpty || text.trim() == '—';
    return SizedBox(
      width: absence ? 52 : 56,
      child: Center(
        child: Text(
          empty ? '—' : text,
          textAlign: TextAlign.center,
          style: TextStyle(
            color: empty
                ? const Color(0xFFCBD5E1)
                : absence
                ? const Color(0xFF64748B)
                : const Color(0xFF0F172A),
            fontWeight: absence ? FontWeight.w600 : FontWeight.w800,
            fontSize: 13,
          ),
        ),
      ),
    );
  }
}

class _EmptyCard extends StatelessWidget {
  const _EmptyCard({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: Text(text, textAlign: TextAlign.center),
    );
  }
}

class _Message extends StatelessWidget {
  const _Message({
    required this.icon,
    required this.text,
    required this.onRetry,
  });

  final IconData icon;
  final String text;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(24),
      children: [
        Icon(icon, size: 52),
        const SizedBox(height: 12),
        Text(text, textAlign: TextAlign.center),
        const SizedBox(height: 16),
        FilledButton.tonal(
          onPressed: onRetry,
          child: const Text('Tentar novamente'),
        ),
      ],
    );
  }
}

class _Sheet {
  const _Sheet({
    required this.title,
    required this.columns,
    required this.rows,
    this.badge,
    this.average,
  });

  final String title;
  final String? badge;
  final List<String> columns;
  final List<_SheetRow> rows;
  final double? average;
}

class _ColumnLabel {
  const _ColumnLabel({
    required this.primary,
    this.secondary,
    this.isAbsence = false,
  });

  final String primary;
  final String? secondary;
  final bool isAbsence;
}

class _SheetRow {
  const _SheetRow({
    required this.subject,
    required this.values,
    this.subjectName,
  });

  final String subject;
  final String? subjectName;
  final List<String> values;
}

class _SubjectMark {
  const _SubjectMark(this.icon, this.color);
  final IconData icon;
  final Color color;
}

({double? average, double? delta}) _summary(GradeBoard board) {
  final periods = _orderedPeriods(board.periods);
  final current = periods.isEmpty ? null : _periodAverage(periods.last);
  final previous = periods.length < 2
      ? null
      : _periodAverage(periods[periods.length - 2]);
  return (
    average: current,
    delta: current != null && previous != null ? current - previous : null,
  );
}

List<GradePeriod> _orderedPeriods(List<GradePeriod> periods) {
  final copy = [
    for (final period in periods)
      if (period.term >= 1 && period.term <= 3) period,
  ];
  copy.sort((a, b) {
    final year = a.schoolYear.compareTo(b.schoolYear);
    if (year != 0) return year;
    return a.term.compareTo(b.term);
  });
  return copy;
}

double? _periodAverage(GradePeriod period) {
  if (period.columns.isEmpty || period.rows.isEmpty) return null;
  final column = _averageColumn(period.columns.map((column) => column.title)) ??
      period.columns.length - 1;
  final values = <double>[];
  final id = '${period.columns[column].id}';
  for (final row in period.rows) {
    final value = _parseGrade(row.grades[id] ?? '');
    if (value != null) values.add(value);
  }
  if (values.isEmpty) return null;
  return values.reduce((a, b) => a + b) / values.length;
}

_Sheet _sheetFromPeriod(GradePeriod period) {
  final index = _averageColumn(period.columns.map((column) => column.title));
  return _Sheet(
    title: period.title,
    average: _periodAverage(period),
    columns: [
      for (var i = 0; i < period.columns.length; i++)
        if (index == null || i != index) period.columns[i].title,
      if (index != null) period.columns[index].title,
    ],
    rows: [
      for (final row in period.rows)
        _SheetRow(
          subject: row.subject,
          subjectName: row.subjectName,
          values: [
            for (var i = 0; i < period.columns.length; i++)
              if (index == null || i != index)
                _showGrade(row.grades['${period.columns[i].id}'] ?? ''),
            if (index != null)
              _showGrade(row.grades['${period.columns[index].id}'] ?? ''),
          ],
        ),
    ],
  );
}

_Sheet _sheetFromReport(ReportCard card) {
  final index = _averageColumn(card.columns.map((column) => column.name));
  final columns = [
    for (var i = 0; i < card.columns.length; i++)
      if (index == null || i != index) card.columns[i],
    if (index != null) card.columns[index],
  ];
  final values = <double>[];
  final rows = <_SheetRow>[];
  for (final subject in card.subjects) {
    final cells = <String>[];
    for (final column in columns) {
      final shown = _showGrade('${subject.grades[column.code] ?? ''}');
      cells.add(shown == 'null' ? '—' : shown);
      if (index != null && column.code == card.columns[index].code) {
        final number = _parseGrade(shown);
        if (number != null) values.add(number);
      }
    }
    rows.add(
      _SheetRow(
        subject: subject.subject,
        subjectName: subject.name,
        values: cells,
      ),
    );
  }
  if (index == null) {
    for (final row in rows) {
      if (row.values.isEmpty) continue;
      final number = _parseGrade(row.values.last);
      if (number != null) values.add(number);
    }
  }
  final heading = _reportHeading(card);
  return _Sheet(
    title: heading.title,
    badge: heading.badge,
    columns: columns.map((column) => column.name).toList(),
    rows: rows,
    average: values.isEmpty
        ? null
        : values.reduce((a, b) => a + b) / values.length,
  );
}

({String title, String? badge}) _reportHeading(ReportCard card) {
  final chunks = <String>[
    if (card.schoolYear != null && card.schoolYear! > 0) '${card.schoolYear}',
    ..._splitHeadingParts(card.period),
    ..._splitHeadingParts(card.title),
  ];

  final headline = <String>[];
  String? badge;
  for (final chunk in chunks) {
    final lower = chunk.toLowerCase();
    if (lower.contains('boletim') ||
        lower == 'oficial' ||
        lower.contains('demonstrativo')) {
      badge ??= lower.contains('oficial') ? 'Boletim oficial' : chunk;
      continue;
    }
    if (!headline.any((part) => part.toLowerCase() == lower)) {
      headline.add(chunk);
    }
  }

  if (headline.isEmpty) {
    return (title: badge ?? 'Boletim', badge: null);
  }
  return (title: headline.join(' · '), badge: badge);
}

List<String> _splitHeadingParts(String? value) {
  final text = value?.trim() ?? '';
  if (text.isEmpty) return const [];
  return text
      .split(RegExp(r'\s*[·•|]\s*'))
      .map((part) => part.trim())
      .where((part) => part.isNotEmpty)
      .toList();
}

_ColumnLabel _columnLabel(String name) {
  final raw = name.trim();
  if (raw.isEmpty) return const _ColumnLabel(primary: '—');

  final lower = raw.toLowerCase();
  final isAbsence = lower.contains('falta');
  final periodMatch = RegExp(r'(\d+)\s*[ºªo]').firstMatch(raw);
  final period = periodMatch != null ? '${periodMatch.group(1)}º' : null;

  if (isAbsence) {
    return _ColumnLabel(
      primary: period ?? 'Falt.',
      secondary: 'Falt.',
      isAbsence: true,
    );
  }

  final looksLikePeriod =
      period != null &&
      (lower.contains('trim') ||
          lower.contains('bim') ||
          lower.contains('sem') ||
          lower.contains('etapa') ||
          lower.contains('periodo') ||
          lower.contains('período') ||
          lower == period.toLowerCase());
  if (looksLikePeriod) {
    return _ColumnLabel(primary: period, secondary: 'Nota');
  }

  if (_tituloEhMedia(raw)) {
    return const _ColumnLabel(primary: 'Média');
  }

  if (raw.length <= 10) {
    return _ColumnLabel(primary: raw);
  }

  final first = raw.split(RegExp(r'\s*[·•\-–]\s*')).first.trim();
  return _ColumnLabel(
    primary: first.length <= 12 ? first : '${first.substring(0, 11)}…',
  );
}

bool _tituloEhMedia(String title) {
  const accents = {
    'á': 'a',
    'à': 'a',
    'ã': 'a',
    'â': 'a',
    'é': 'e',
    'ê': 'e',
    'í': 'i',
    'ó': 'o',
    'ô': 'o',
    'õ': 'o',
    'ú': 'u',
    'ç': 'c',
  };
  final normalized = title.toLowerCase().split('').map((char) {
    return accents[char] ?? char;
  }).join();
  return RegExp(r'(^|[^a-z])medias?([^a-z]|$)').hasMatch(normalized);
}

int? _averageColumn(Iterable<String> titles) {
  final list = titles.toList();
  for (var i = 0; i < list.length; i++) {
    if (_tituloEhMedia(list[i])) return i;
  }
  return null;
}

double? _parseGrade(String raw) {
  final text = raw.trim().replaceAll(',', '.');
  if (text.isEmpty || text == '—' || text == '-' || text == 'null') return null;
  return double.tryParse(text);
}

String _showGrade(String raw) {
  final text = raw.trim();
  if (text.isEmpty || text == 'null') return '—';
  return text.replaceAll('.', ',');
}

String _formatNumber(double value) =>
    value.toStringAsFixed(2).replaceAll('.', ',');

String _signed(double value) {
  final text = _formatNumber(value.abs());
  if (value > 0) return '+$text';
  if (value < 0) return '-$text';
  return text;
}

_SubjectMark _subjectMark(String name) {
  final text = name.toLowerCase();
  if (text.contains('bio')) return const _SubjectMark(Icons.eco, Color(0xFF16A34A));
  if (text.contains('quím') || text.contains('quim')) {
    return const _SubjectMark(Icons.science, Color(0xFFEA580C));
  }
  if (text.contains('fís') || text.contains('fis')) {
    return const _SubjectMark(Icons.bolt, Color(0xFF7C3AED));
  }
  if (text.contains('geo')) return const _SubjectMark(Icons.public, Color(0xFF0891B2));
  if (text.contains('hist')) {
    return const _SubjectMark(Icons.menu_book, Color(0xFFB45309));
  }
  if (text.contains('port') || text.contains('líng') || text.contains('ling')) {
    return const _SubjectMark(Icons.translate, Color(0xFF2563EB));
  }
  if (text.contains('mat')) {
    return const _SubjectMark(Icons.calculate, Color(0xFF1D4ED8));
  }
  if (text.contains('socio')) return const _SubjectMark(Icons.groups, Color(0xFF7C3AED));
  if (text.contains('ingl') || text.contains('arte')) {
    return const _SubjectMark(Icons.palette_outlined, Color(0xFFDB2777));
  }
  return const _SubjectMark(Icons.menu_book_outlined, Color(0xFF1649D8));
}
