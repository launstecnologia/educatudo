import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/widgets/family_header.dart';
import '../data/grades_repository.dart';
import '../domain/subject_performance.dart';

class SubjectPerformancePage extends ConsumerWidget {
  const SubjectPerformancePage({
    required this.studentId,
    required this.subject,
    super.key,
  });

  final int studentId;
  final String subject;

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
    final item = _match(series, subject);
    final loading = item == null && (remote.isLoading || board.isLoading);
    final failed = item == null && remote.hasError && board.hasError;

    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: FamilyHeader(
        title: item?.subjectName ?? subject,
        subtitle: 'Desempenho nos trimestres.',
      ),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : failed
          ? _Status(
              text: 'Não foi possível carregar o desempenho.',
              onRetry: () {
                ref.invalidate(subjectPerformanceProvider(studentId));
                ref.invalidate(gradeBoardProvider(studentId));
              },
            )
          : item == null || item.points.isEmpty
          ? const _Status(
              text: 'Ainda não há média deste componente nos trimestres.',
            )
          : ListView(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
              children: [
                Container(
                  padding: const EdgeInsets.fromLTRB(8, 16, 12, 8),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(22),
                    border: Border.all(color: const Color(0xFFE2E8F0)),
                  ),
                  child: SizedBox(
                    height: 240,
                    child: CustomPaint(
                      painter: _TrendPainter(item.points),
                      child: const SizedBox.expand(),
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                for (final point in item.points)
                  Container(
                    margin: const EdgeInsets.only(bottom: 8),
                    padding: const EdgeInsets.symmetric(
                      horizontal: 16,
                      vertical: 14,
                    ),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: const Color(0xFFE2E8F0)),
                    ),
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                            point.schoolYear > 0
                                ? '${point.schoolYear} · ${point.label}'
                                : point.label,
                            style: const TextStyle(fontWeight: FontWeight.w700),
                          ),
                        ),
                        Text(
                          _format(point.average),
                          style: const TextStyle(
                            color: Color(0xFF1649D8),
                            fontWeight: FontWeight.w800,
                            fontSize: 16,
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

SubjectPerformance? _match(List<SubjectPerformance> items, String subject) {
  final key = subject.trim().toUpperCase();
  for (final item in items) {
    if (item.subject.toUpperCase() == key ||
        item.subjectName.toUpperCase() == key) {
      return item;
    }
  }
  return null;
}

String _format(double value) => value.toStringAsFixed(2).replaceAll('.', ',');

class _Status extends StatelessWidget {
  const _Status({required this.text, this.onRetry});

  final String text;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(text, textAlign: TextAlign.center),
            if (onRetry != null) ...[
              const SizedBox(height: 12),
              FilledButton(onPressed: onRetry, child: const Text('Tentar novamente')),
            ],
          ],
        ),
      ),
    );
  }
}

class _TrendPainter extends CustomPainter {
  _TrendPainter(this.points);

  final List<PerformancePoint> points;

  @override
  void paint(Canvas canvas, Size size) {
    if (points.isEmpty) return;
    const left = 36.0;
    const bottom = 28.0;
    final chart = Rect.fromLTWH(left, 8, size.width - left - 8, size.height - bottom - 8);
    var minValue = points.first.average;
    var maxValue = points.first.average;
    for (final point in points) {
      if (point.average < minValue) minValue = point.average;
      if (point.average > maxValue) maxValue = point.average;
    }
    final span = maxValue - minValue;
    final pad = span == 0 ? 0.5 : span * 0.2;
    minValue -= pad;
    maxValue += pad;

    final grid = Paint()
      ..color = const Color(0xFFE2E8F0)
      ..strokeWidth = 1;
    final label = TextPainter(textDirection: TextDirection.ltr);
    for (var step = 0; step < 3; step++) {
      final t = step / 2;
      final y = chart.bottom - (chart.height * t);
      canvas.drawLine(Offset(chart.left, y), Offset(chart.right, y), grid);
      final value = minValue + ((maxValue - minValue) * t);
      label.text = TextSpan(
        text: _format(value),
        style: const TextStyle(color: Color(0xFF94A3B8), fontSize: 10),
      );
      label.layout(maxWidth: left - 4);
      label.paint(canvas, Offset(0, y - label.height / 2));
    }

    final spots = <Offset>[];
    for (var i = 0; i < points.length; i++) {
      final x = points.length == 1
          ? chart.center.dx
          : chart.left + (chart.width * i / (points.length - 1));
      final t = (points[i].average - minValue) / (maxValue - minValue);
      spots.add(Offset(x, chart.bottom - (chart.height * t)));
    }

    final line = Paint()
      ..color = const Color(0xFF1649D8)
      ..strokeWidth = 3
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round;
    if (spots.length > 1) {
      final path = Path()..moveTo(spots.first.dx, spots.first.dy);
      for (final spot in spots.skip(1)) {
        path.lineTo(spot.dx, spot.dy);
      }
      canvas.drawPath(path, line);
    }

    final manyYears = points.map((point) => point.schoolYear).toSet().length > 1;
    for (var i = 0; i < spots.length; i++) {
      canvas.drawCircle(spots[i], 6, Paint()..color = Colors.white);
      canvas.drawCircle(
        spots[i],
        6,
        Paint()
          ..color = const Color(0xFF1649D8)
          ..style = PaintingStyle.stroke
          ..strokeWidth = 3,
      );
      label.text = TextSpan(
        text: _format(points[i].average),
        style: const TextStyle(
          color: Color(0xFF1649D8),
          fontSize: 11,
          fontWeight: FontWeight.w800,
        ),
      );
      label.layout();
      label.paint(
        canvas,
        Offset(spots[i].dx - label.width / 2, spots[i].dy - label.height - 8),
      );
      final axis = manyYears
          ? '${points[i].schoolYear} ${points[i].term}º'
          : '${points[i].term}º';
      label.text = TextSpan(
        text: axis,
        style: const TextStyle(
          color: Color(0xFF64748B),
          fontSize: 12,
          fontWeight: FontWeight.w700,
        ),
      );
      label.layout();
      label.paint(
        canvas,
        Offset(spots[i].dx - label.width / 2, chart.bottom + 8),
      );
    }
  }

  @override
  bool shouldRepaint(covariant _TrendPainter oldDelegate) =>
      oldDelegate.points != points;
}
