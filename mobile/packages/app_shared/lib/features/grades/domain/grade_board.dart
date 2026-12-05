class GradeBoard {
  const GradeBoard({required this.events, required this.periods});

  final List<ExamEvent> events;
  final List<GradePeriod> periods;

  factory GradeBoard.fromJson(Map<String, dynamic> json) {
    final events = json['events'];
    final periods = json['periods'];
    return GradeBoard(
      events: events is List
          ? events
                .whereType<Map>()
                .map(
                  (item) => ExamEvent.fromJson(
                    item.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .toList()
          : const [],
      periods: periods is List
          ? periods
                .whereType<Map>()
                .map(
                  (item) => GradePeriod.fromJson(
                    item.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .toList()
          : const [],
    );
  }
}

class ExamEvent {
  const ExamEvent({
    required this.id,
    required this.title,
    required this.eventName,
    required this.date,
    required this.gradesReleased,
  });

  final int id;
  final String title;
  final String? eventName;
  final DateTime? date;
  final bool gradesReleased;

  factory ExamEvent.fromJson(Map<String, dynamic> json) {
    final rawDate = json['date']?.toString();
    return ExamEvent(
      id: (json['id'] as num? ?? 0).toInt(),
      title: json['title']?.toString().trim().isNotEmpty == true
          ? json['title'].toString()
          : 'Prova',
      eventName: json['event_name']?.toString(),
      date: rawDate == null || rawDate.isEmpty ? null : DateTime.tryParse(rawDate),
      gradesReleased: json['grades_released'] == true || json['grades_released'] == 1,
    );
  }
}

class GradePeriod {
  const GradePeriod({
    required this.title,
    required this.columns,
    required this.rows,
    this.schoolYear = 0,
    this.term = 0,
  });

  final String title;
  final int schoolYear;
  final int term;
  final List<GradeColumn> columns;
  final List<GradeRow> rows;

  factory GradePeriod.fromJson(Map<String, dynamic> json) {
    final columns = json['columns'];
    final rows = json['rows'];
    return GradePeriod(
      title: json['title']?.toString().trim().isNotEmpty == true
          ? json['title'].toString()
          : 'Notas',
      schoolYear: int.tryParse('${json['school_year']}') ?? 0,
      term: int.tryParse('${json['term']}') ?? 0,
      columns: columns is List
          ? columns
                .whereType<Map>()
                .map(
                  (item) => GradeColumn.fromJson(
                    item.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .toList()
          : const [],
      rows: rows is List
          ? rows
                .whereType<Map>()
                .map(
                  (item) => GradeRow.fromJson(
                    item.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .toList()
          : const [],
    );
  }
}

class GradeColumn {
  const GradeColumn({required this.id, required this.title});

  final int id;
  final String title;

  factory GradeColumn.fromJson(Map<String, dynamic> json) {
    return GradeColumn(
      id: (json['id'] as num? ?? 0).toInt(),
      title: json['title']?.toString().trim().isNotEmpty == true
          ? json['title'].toString()
          : 'Nota',
    );
  }
}

class GradeRow {
  const GradeRow({
    required this.subject,
    required this.grades,
    this.subjectName,
  });

  final String subject;
  final String? subjectName;
  final Map<String, String> grades;

  factory GradeRow.fromJson(Map<String, dynamic> json) {
    final raw = json['grades'];
    final grades = <String, String>{};
    if (raw is Map) {
      raw.forEach((key, value) {
        grades['$key'] = value?.toString() ?? '';
      });
    }
    final subjectName = json['subject_name']?.toString().trim();
    return GradeRow(
      subject: json['subject']?.toString().trim().isNotEmpty == true
          ? json['subject'].toString()
          : 'Matéria',
      subjectName: subjectName == null || subjectName.isEmpty
          ? null
          : subjectName,
      grades: grades,
    );
  }
}
