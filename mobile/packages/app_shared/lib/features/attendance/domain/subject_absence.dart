class AbsenceDay {
  const AbsenceDay({
    required this.date,
    required this.situation,
    this.note,
  });

  final DateTime date;
  final String situation;
  final String? note;

  factory AbsenceDay.fromJson(Map<String, dynamic> json) {
    final rawDate = json['date']?.toString() ?? '';
    final parsed = DateTime.tryParse(rawDate) ?? DateTime.fromMillisecondsSinceEpoch(0);
    final note = json['note']?.toString().trim();
    return AbsenceDay(
      date: parsed,
      situation: json['situation']?.toString().trim().isNotEmpty == true
          ? json['situation'].toString()
          : 'falta',
      note: note != null && note.isNotEmpty ? note : null,
    );
  }
}

class SubjectAbsence {
  const SubjectAbsence({
    required this.subject,
    required this.subjectName,
    required this.absences,
    required this.periods,
  });

  final String subject;
  final String subjectName;
  final double absences;
  final List<AbsencePeriod> periods;

  factory SubjectAbsence.fromJson(Map<String, dynamic> json) {
    final periods = json['periods'];
    final name = json['subject_name']?.toString().trim();
    return SubjectAbsence(
      subject: json['subject']?.toString().trim().isNotEmpty == true
          ? json['subject'].toString()
          : 'Disciplina',
      subjectName: name != null && name.isNotEmpty
          ? name
          : (json['subject']?.toString() ?? 'Disciplina'),
      absences: double.tryParse('${json['absences']}'.replaceAll(',', '.')) ?? 0,
      periods: periods is List
          ? periods
                .whereType<Map>()
                .map(
                  (item) => AbsencePeriod.fromJson(
                    item.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .toList()
          : const [],
    );
  }
}

class AbsencePeriod {
  const AbsencePeriod({
    required this.schoolYear,
    required this.term,
    required this.label,
    required this.eventName,
    required this.absences,
    this.note,
    this.days = const [],
  });

  final int schoolYear;
  final int term;
  final String label;
  final String eventName;
  final double absences;
  final String? note;
  final List<AbsenceDay> days;

  factory AbsencePeriod.fromJson(Map<String, dynamic> json) {
    final note = json['note']?.toString().trim();
    final days = json['days'];
    return AbsencePeriod(
      schoolYear: int.tryParse('${json['school_year']}') ?? 0,
      term: int.tryParse('${json['term']}') ?? 0,
      label: json['label']?.toString().trim().isNotEmpty == true
          ? json['label'].toString()
          : 'Período',
      eventName: json['event_name']?.toString().trim() ?? '',
      absences:
          double.tryParse('${json['absences']}'.replaceAll(',', '.')) ?? 0,
      note: note != null && note.isNotEmpty ? note : null,
      days: days is List
          ? days
                .whereType<Map>()
                .map(
                  (item) => AbsenceDay.fromJson(
                    item.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .where((day) => day.date.millisecondsSinceEpoch > 0)
                .toList()
          : const [],
    );
  }
}
