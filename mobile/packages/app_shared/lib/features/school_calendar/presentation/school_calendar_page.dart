import 'package:flutter/material.dart';

import '../../../core/widgets/family_header.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../data/school_calendar_repository.dart';
import '../domain/school_event.dart';

class SchoolCalendarPage extends ConsumerWidget {
  const SchoolCalendarPage({required this.studentId, super.key});
  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final year = ref.watch(selectedCalendarYearProvider(studentId));
    final state = ref.watch(
      yearCalendarProvider((studentId: studentId, year: year)),
    );
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: FamilyHeader(
        title: 'Calendário',
        subtitle: 'Dias letivos e avisos de $year.',
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(
          yearCalendarProvider((studentId: studentId, year: year)).future,
        ),
        child: state.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (_, _) => ListView(
            padding: const EdgeInsets.all(24),
            children: [
              const Icon(Icons.event_busy_outlined, size: 52),
              const Text(
                'Não foi possível carregar o calendário.',
                textAlign: TextAlign.center,
              ),
              FilledButton.tonal(
                onPressed: () => ref.invalidate(
                  yearCalendarProvider((studentId: studentId, year: year)),
                ),
                child: const Text('Tentar novamente'),
              ),
            ],
          ),
          data: (board) {
            final List<int> years = board.years.isEmpty ? [year] : board.years;
            if (board.years.isNotEmpty && !board.years.contains(year)) {
              WidgetsBinding.instance.addPostFrameCallback((_) {
                if (!context.mounted) return;
                ref
                    .read(selectedCalendarYearProvider(studentId).notifier)
                    .select(board.years.first);
              });
            }
            return _MonthBoard(
              key: ValueKey(year),
              year: year,
              years: years,
              events: board.events,
              onYear: (next) => ref
                  .read(selectedCalendarYearProvider(studentId).notifier)
                  .select(next),
            );
          },
        ),
      ),
    );
  }
}

class _MonthBoard extends StatefulWidget {
  const _MonthBoard({
    required this.year,
    required this.years,
    required this.events,
    required this.onYear,
    super.key,
  });

  final int year;
  final List<int> years;
  final List<SchoolEvent> events;
  final ValueChanged<int> onYear;

  @override
  State<_MonthBoard> createState() => _MonthBoardState();
}

class _MonthBoardState extends State<_MonthBoard> {
  late int _month;
  late final PageController _pages;
  DateTime? _selected;

  @override
  void initState() {
    super.initState();
    final first = widget.events.isEmpty ? null : widget.events.first.startsAt.toLocal();
    _month = first?.month ?? 1;
    _pages = PageController(initialPage: _month - 1);
    _selected = first == null
        ? null
        : DateTime(widget.year, first.month, first.day);
  }

  @override
  void dispose() {
    _pages.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final selected = _selected;
    final dayEvents = selected == null
        ? const <SchoolEvent>[]
        : _eventsOn(widget.events, selected);
    final categories = <String>{
      for (final event in widget.events) event.category,
    }.toList();

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
      children: [
        _YearBar(
          years: widget.years,
          selected: widget.year,
          onSelected: widget.onYear,
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            IconButton(
              onPressed: _month == 1 ? null : () => _changeMonth(_month - 1),
              icon: const Icon(Icons.chevron_left),
            ),
            Expanded(
              child: Text(
                '${_months[_month - 1]} ${widget.year}',
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.titleMedium?.copyWith(
                  fontWeight: FontWeight.w800,
                ),
              ),
            ),
            IconButton(
              onPressed: _month == 12 ? null : () => _changeMonth(_month + 1),
              icon: const Icon(Icons.chevron_right),
            ),
          ],
        ),
        const SizedBox(height: 4),
        const _WeekHeader(),
        const SizedBox(height: 4),
        SizedBox(
          height: 288,
          child: PageView.builder(
            controller: _pages,
            itemCount: 12,
            onPageChanged: (index) {
              final month = index + 1;
              if (month == _month) return;
              setState(() {
                _month = month;
                _selected = null;
              });
            },
            itemBuilder: (context, index) => _MonthGrid(
              year: widget.year,
              month: index + 1,
              events: widget.events,
              selected: selected,
              onDay: _openDay,
            ),
          ),
        ),
        if (categories.isNotEmpty) ...[
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              for (final category in categories)
                _Legend(label: category, color: _markColor(category)),
            ],
          ),
        ],
        const SizedBox(height: 16),
        Text(
          selected == null
              ? 'Toque em um dia'
              : '${selected.day} de ${_months[selected.month - 1]}',
          style: Theme.of(context).textTheme.titleMedium?.copyWith(
            fontWeight: FontWeight.w800,
          ),
        ),
        const SizedBox(height: 8),
        if (selected != null && dayEvents.isEmpty)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(16),
              child: Text('Nenhum evento neste dia.'),
            ),
          )
        else
          for (final event in dayEvents) _DayEvent(event: event),
      ],
    );
  }

  void _changeMonth(int month) {
    _pages.animateToPage(
      month - 1,
      duration: const Duration(milliseconds: 260),
      curve: Curves.easeOut,
    );
  }

  Future<void> _openDay(DateTime day) async {
    setState(() => _selected = day);
    final events = _eventsOn(widget.events, day);
    if (events.isEmpty || !mounted) return;
    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.white,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (sheetContext) => _DayEventsSheet(day: day, events: events),
    );
  }
}

class _WeekHeader extends StatelessWidget {
  const _WeekHeader();

  @override
  Widget build(BuildContext context) {
    const labels = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S'];
    return Row(
      children: [
        for (final label in labels)
          Expanded(
            child: Text(
              label,
              textAlign: TextAlign.center,
              style: const TextStyle(
                fontWeight: FontWeight.w700,
                color: Color(0xFF64748B),
              ),
            ),
          ),
      ],
    );
  }
}

class _MonthGrid extends StatelessWidget {
  const _MonthGrid({
    required this.year,
    required this.month,
    required this.events,
    required this.selected,
    required this.onDay,
  });

  final int year;
  final int month;
  final List<SchoolEvent> events;
  final DateTime? selected;
  final ValueChanged<DateTime> onDay;

  @override
  Widget build(BuildContext context) {
    final first = DateTime(year, month, 1);
    final days = DateTime(year, month + 1, 0).day;
    final leading = first.weekday % 7;
    final total = leading + days;
    final rows = (total / 7).ceil();
    return Column(
      children: [
        for (var row = 0; row < rows; row++)
          Row(
            children: [
              for (var column = 0; column < 7; column++)
                Expanded(
                  child: _cell(context, row * 7 + column - leading + 1, days),
                ),
            ],
          ),
      ],
    );
  }

  Widget _cell(BuildContext context, int day, int days) {
    if (day < 1 || day > days) return const SizedBox(height: 48);
    final date = DateTime(year, month, day);
    final marked = _eventsOn(events, date);
    final isSelected =
        selected != null &&
        selected!.year == date.year &&
        selected!.month == date.month &&
        selected!.day == date.day;
    final color = marked.isEmpty ? null : _markColor(marked.first.category);
    return Padding(
      padding: const EdgeInsets.all(2),
      child: Material(
        color: color ?? Colors.transparent,
        borderRadius: BorderRadius.circular(10),
        child: InkWell(
          borderRadius: BorderRadius.circular(10),
          onTap: () => onDay(date),
          child: Container(
            height: 44,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(10),
              border: isSelected
                  ? Border.all(color: const Color(0xFF1E3A5F), width: 2)
                  : null,
            ),
            child: Text(
              '$day',
              style: TextStyle(
                fontWeight: marked.isEmpty ? FontWeight.w500 : FontWeight.w800,
                color: const Color(0xFF0F172A),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Legend extends StatelessWidget {
  const _Legend({required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 12,
          height: 12,
          decoration: BoxDecoration(color: color, shape: BoxShape.circle),
        ),
        const SizedBox(width: 4),
        Text(label, style: const TextStyle(fontSize: 12)),
      ],
    );
  }
}

class _DayEventsSheet extends StatelessWidget {
  const _DayEventsSheet({required this.day, required this.events});

  final DateTime day;
  final List<SchoolEvent> events;

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.75),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 8),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Center(
                child: Container(
                  width: 40,
                  height: 4,
                  margin: const EdgeInsets.only(bottom: 16),
                  decoration: BoxDecoration(
                    color: const Color(0xFFE2E8F0),
                    borderRadius: BorderRadius.circular(4),
                  ),
                ),
              ),
              Text(
                '${day.day} de ${_months[day.month - 1]}',
                style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 4),
              Text(
                events.length == 1 ? '1 evento neste dia' : '${events.length} eventos neste dia',
                style: const TextStyle(color: Color(0xFF64748B)),
              ),
              const SizedBox(height: 12),
              Flexible(
                child: ListView.separated(
                  shrinkWrap: true,
                  itemCount: events.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 10),
                  itemBuilder: (context, index) => _EventDetail(event: events[index]),
                ),
              ),
              const SizedBox(height: 8),
              SizedBox(
                width: double.infinity,
                child: TextButton(
                  onPressed: () => Navigator.pop(context),
                  child: const Text('Fechar'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _EventDetail extends StatelessWidget {
  const _EventDetail({required this.event});

  final SchoolEvent event;

  @override
  Widget build(BuildContext context) {
    final description = event.description?.trim() ?? '';
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FAFC),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                width: 10,
                height: 10,
                decoration: BoxDecoration(
                  color: _markColor(event.category),
                  shape: BoxShape.circle,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  event.category,
                  style: const TextStyle(color: Color(0xFF64748B), fontWeight: FontWeight.w700),
                ),
              ),
              Text(_eventWhen(event), style: const TextStyle(color: Color(0xFF64748B))),
            ],
          ),
          const SizedBox(height: 8),
          Text(event.title, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
          if (event.location?.trim().isNotEmpty == true) ...[
            const SizedBox(height: 6),
            Text(event.location!.trim(), style: const TextStyle(color: Color(0xFF334155))),
          ],
          if (description.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(description, style: const TextStyle(color: Color(0xFF334155), height: 1.35)),
          ],
        ],
      ),
    );
  }
}

String _eventWhen(SchoolEvent event) {
  if (event.allDay) return 'Dia inteiro';
  final start = event.startsAt.toLocal();
  final end = event.endsAt?.toLocal();
  final startText = _clock(start);
  if (end == null) return startText;
  final endText = _clock(end);
  if (endText == startText) return startText;
  return '$startText – $endText';
}

String _clock(DateTime time) =>
    '${time.hour.toString().padLeft(2, '0')}:${time.minute.toString().padLeft(2, '0')}';

class _DayEvent extends StatelessWidget {
  const _DayEvent({required this.event});

  final SchoolEvent event;

  @override
  Widget build(BuildContext context) {
    final local = event.startsAt.toLocal();
    final when = event.allDay
        ? 'Dia inteiro'
        : '${local.hour.toString().padLeft(2, '0')}:${local.minute.toString().padLeft(2, '0')}';
    return Card(
      child: ListTile(
        leading: Container(
          width: 10,
          height: 36,
          decoration: BoxDecoration(
            color: _markColor(event.category),
            borderRadius: BorderRadius.circular(8),
          ),
        ),
        title: Text(event.title),
        subtitle: Text(
          [
            event.category,
            when,
            if (event.location?.trim().isNotEmpty == true) event.location!.trim(),
          ].join(' · '),
        ),
      ),
    );
  }
}

class _YearBar extends StatelessWidget {
  const _YearBar({
    required this.years,
    required this.selected,
    required this.onSelected,
  });

  final List<int> years;
  final int selected;
  final ValueChanged<int> onSelected;

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          for (final year in years) ...[
            ChoiceChip(
              label: Text('$year'),
              selected: year == selected,
              onSelected: (_) => onSelected(year),
            ),
            const SizedBox(width: 8),
          ],
        ],
      ),
    );
  }
}

List<SchoolEvent> _eventsOn(List<SchoolEvent> events, DateTime day) {
  final date = DateTime(day.year, day.month, day.day);
  return [
    for (final event in events)
      if (_covers(event, date)) event,
  ];
}

bool _covers(SchoolEvent event, DateTime date) {
  final startAt = event.startsAt.toLocal();
  final endAt = (event.endsAt ?? event.startsAt).toLocal();
  final start = DateTime(startAt.year, startAt.month, startAt.day);
  final end = DateTime(endAt.year, endAt.month, endAt.day);
  return !date.isBefore(start) && !date.isAfter(end);
}

Color _markColor(String category) {
  final name = category.toLowerCase();
  const colors = <String, Color>{
    'feriado': Color(0xFFFEE2E2),
    'recesso': Color(0xFFFEF3C7),
    'reposição': Color(0xFFDCFCE7),
    'reposicao': Color(0xFFDCFCE7),
    'suspens': Color(0xFFF3F4F6),
    'avalia': Color(0xFFEDE9FE),
    'reuni': Color(0xFFCCFBF1),
    'passeio': Color(0xFFFFEDD5),
    'apresenta': Color(0xFFFCE7F3),
    'evento': Color(0xFFDBEAFE),
  };
  for (final entry in colors.entries) {
    if (name.contains(entry.key)) return entry.value;
  }
  return const Color(0xFFDBEAFE);
}

const _months = [
  'Janeiro',
  'Fevereiro',
  'Março',
  'Abril',
  'Maio',
  'Junho',
  'Julho',
  'Agosto',
  'Setembro',
  'Outubro',
  'Novembro',
  'Dezembro',
];
