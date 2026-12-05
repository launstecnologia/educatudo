import 'grade_board.dart';

class SubjectPerformance {
  const SubjectPerformance({
    required this.subject,
    required this.subjectName,
    required this.points,
  });

  final String subject;
  final String subjectName;
  final List<PerformancePoint> points;

  factory SubjectPerformance.fromJson(Map<String, dynamic> json) {
    final points = json['points'];
    final name = json['subject_name']?.toString().trim();
    return SubjectPerformance(
      subject: json['subject']?.toString() ?? '',
      subjectName: name != null && name.isNotEmpty
          ? name
          : (json['subject']?.toString() ?? 'Componente'),
      points: points is List
          ? points
                .whereType<Map>()
                .map(
                  (item) => PerformancePoint.fromJson(
                    item.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .toList()
          : const [],
    );
  }
}

class PerformancePoint {
  const PerformancePoint({
    required this.schoolYear,
    required this.term,
    required this.label,
    required this.average,
  });

  final int schoolYear;
  final int term;
  final String label;
  final double average;

  factory PerformancePoint.fromJson(Map<String, dynamic> json) {
    return PerformancePoint(
      schoolYear: int.tryParse('${json['school_year']}') ?? 0,
      term: int.tryParse('${json['term']}') ?? 0,
      label: json['label']?.toString().trim().isNotEmpty == true
          ? json['label'].toString()
          : '${json['term']}º trimestre',
      average:
          double.tryParse('${json['average']}'.replaceAll(',', '.')) ?? 0,
    );
  }
}

List<SubjectPerformance> performanceFromBoard(GradeBoard board) {
  final names = <String, SubjectPerformance>{};
  final grouped = <String, Map<String, PerformancePoint>>{};
  final periods = [...board.periods]..sort((a, b) {
    final year = a.schoolYear.compareTo(b.schoolYear);
    return year != 0 ? year : a.term.compareTo(b.term);
  });
  for (final period in periods) {
    if (period.term < 1 || period.term > 3 || period.columns.isEmpty) {
      continue;
    }
    var index = period.columns.length - 1;
    for (var i = 0; i < period.columns.length; i++) {
      if (_tituloEhMedia(period.columns[i].title)) {
        index = i;
        break;
      }
    }
    final columnId = '${period.columns[index].id}';
    for (final row in period.rows) {
      final value = double.tryParse(
        (row.grades[columnId] ?? '').replaceAll(',', '.'),
      );
      if (value == null) continue;
      final key = row.subject.toUpperCase();
      final fullName = row.subjectName?.trim();
      names[key] = SubjectPerformance(
        subject: row.subject,
        subjectName: fullName != null && fullName.isNotEmpty
            ? fullName
            : row.subject,
        points: const [],
      );
      grouped.putIfAbsent(key, () => {});
      grouped[key]!['${period.schoolYear}:${period.term}'] = PerformancePoint(
        schoolYear: period.schoolYear,
        term: period.term,
        label: '${period.term}º período',
        average: value,
      );
    }
  }
  return [
    for (final entry in names.entries)
      SubjectPerformance(
        subject: entry.value.subject,
        subjectName: entry.value.subjectName,
        points: _sorted(grouped[entry.key]?.values),
      ),
  ];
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

List<PerformancePoint> _sorted(Iterable<PerformancePoint>? points) {
  final copy = [...?points];
  copy.sort((a, b) {
    final year = a.schoolYear.compareTo(b.schoolYear);
    return year != 0 ? year : a.term.compareTo(b.term);
  });
  return copy;
}
