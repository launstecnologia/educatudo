class Occurrence {
  const Occurrence({
    required this.id,
    required this.title,
    required this.detail,
    required this.severity,
    this.status,
    this.category,
    this.subject,
    this.occurredAt,
    this.followUpAt,
  });

  final int id;
  final String title;
  final String detail;
  final String severity;
  final String? status;
  final String? category;
  final String? subject;
  final DateTime? occurredAt;
  final DateTime? followUpAt;

  factory Occurrence.fromJson(Map<String, dynamic> json) => Occurrence(
    id: int.tryParse('${json['id']}') ?? 0,
    title: json['title']?.toString().trim().isNotEmpty == true
        ? json['title'].toString()
        : 'Ocorrência',
    detail: json['detail']?.toString() ?? '',
    severity: json['severity']?.toString() ?? '',
    status: _text(json['status']),
    category: _text(json['category']),
    subject: _text(json['subject']),
    occurredAt: DateTime.tryParse(json['occurred_at']?.toString() ?? ''),
    followUpAt: DateTime.tryParse(json['follow_up_at']?.toString() ?? ''),
  );

  static String? _text(dynamic value) {
    final text = value?.toString().trim() ?? '';
    return text.isEmpty ? null : text;
  }
}
