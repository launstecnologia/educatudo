class ReportColumn {
  const ReportColumn({required this.code, required this.name});
  final String code, name;
  factory ReportColumn.fromJson(Map<String, dynamic> json) => ReportColumn(
    code: json['codigo']?.toString() ?? '',
    name: json['nome']?.toString() ?? json['codigo']?.toString() ?? 'Nota',
  );
}

class ReportSubject {
  const ReportSubject({
    required this.subject,
    required this.name,
    required this.grades,
  });
  final String subject;
  final String name;
  final Map<String, dynamic> grades;
  factory ReportSubject.fromJson(Map<String, dynamic> json) {
    final name = json['subject_name']?.toString().trim().isNotEmpty == true
        ? json['subject_name'].toString().trim()
        : 'Matéria';
    final raw = json['subject']?.toString().trim() ?? '';
    final subject = _siglaVisivel(raw, name);
    return ReportSubject(
      subject: subject,
      name: name,
      grades: json['grades'] is Map
          ? (json['grades'] as Map).map((k, v) => MapEntry('$k', v))
          : <String, dynamic>{},
    );
  }
}

String _siglaVisivel(String raw, String name) {
  final candidate = raw.isNotEmpty ? raw : name;
  if (_pareceSigla(candidate)) return candidate.toUpperCase();
  return _siglaDoNome(name.isNotEmpty ? name : candidate);
}

bool _pareceSigla(String value) {
  final text = value.trim();
  if (text.isEmpty) return false;
  if (text.contains(' ')) return false;
  return text.length <= 5;
}

String _siglaDoNome(String name) {
  final text = name.trim().toLowerCase();
  if (text.contains('bio')) return 'BIO';
  if (text.contains('quím') || text.contains('quim')) return 'QUI';
  if (text.contains('fís') || text.contains('fis')) return 'FIS';
  if (text.contains('geo')) return 'GEO';
  if (text.contains('hist')) return 'HIS';
  if (text.contains('port') || text.contains('líng') || text.contains('ling')) {
    return 'POR';
  }
  if (text.contains('mat')) return 'MAT';
  if (text.contains('ingl')) return 'ING';
  if (text.contains('arte')) return 'ART';
  if (text.contains('socio')) return 'SOC';
  if (text.contains('filos')) return 'FIL';
  if (text.contains('ed') && text.contains('fis')) return 'EDF';
  final parts = name
      .trim()
      .split(RegExp(r'\s+'))
      .where((part) => part.isNotEmpty)
      .toList();
  if (parts.isEmpty) return 'MAT';
  final buffer = StringBuffer();
  for (final part in parts) {
    buffer.write(part.substring(0, 1).toUpperCase());
    if (buffer.length >= 3) break;
  }
  final sigla = buffer.toString();
  return sigla.isEmpty ? 'MAT' : sigla;
}

class ReportCard {
  const ReportCard({
    required this.ruleId,
    required this.title,
    required this.period,
    required this.columns,
    required this.subjects,
    this.schoolYear,
    this.term,
    this.updatedAt,
  });
  final int ruleId;
  final String title, period;
  final int? schoolYear, term;
  final DateTime? updatedAt;
  final List<ReportColumn> columns;
  final List<ReportSubject> subjects;
  factory ReportCard.fromJson(Map<String, dynamic> json) => ReportCard(
    ruleId: int.tryParse('${json['rule_id']}') ?? 0,
    title: json['title']?.toString() ?? 'Boletim',
    period: json['period']?.toString() ?? '',
    schoolYear: int.tryParse('${json['school_year']}'),
    term: int.tryParse('${json['term']}'),
    updatedAt: DateTime.tryParse(json['updated_at']?.toString() ?? ''),
    columns: _maps(json['columns']).map(ReportColumn.fromJson).toList(),
    subjects: _maps(json['subjects']).map(ReportSubject.fromJson).toList(),
  );
  static Iterable<Map<String, dynamic>> _maps(dynamic value) => value is List
      ? value.whereType<Map>().map((e) => e.map((k, v) => MapEntry('$k', v)))
      : const [];
}
