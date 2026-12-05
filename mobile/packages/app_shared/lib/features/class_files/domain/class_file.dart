class ClassFileSummary {
  const ClassFileSummary({
    required this.id,
    required this.title,
    required this.description,
    required this.subjectName,
    required this.teacherName,
    required this.attachmentsCount,
    this.createdAt,
  });

  final int id;
  final String title;
  final String description;
  final String subjectName;
  final String teacherName;
  final int attachmentsCount;
  final DateTime? createdAt;

  factory ClassFileSummary.fromJson(Map<String, dynamic> json) =>
      ClassFileSummary(
        id: int.tryParse('${json['id']}') ?? 0,
        title: json['title']?.toString().trim().isNotEmpty == true
            ? json['title'].toString()
            : 'Arquivo',
        description: plainTextFromHtml(json['description']?.toString()),
        subjectName: json['subject_name']?.toString().trim() ?? '',
        teacherName: json['teacher_name']?.toString().trim() ?? '',
        attachmentsCount: int.tryParse('${json['attachments_count']}') ?? 0,
        createdAt: DateTime.tryParse(json['created_at']?.toString() ?? ''),
      );
}

String plainTextFromHtml(String? raw) {
  if (raw == null) return '';
  final text = raw
      .replaceAll(RegExp(r'<br\s*/?>', caseSensitive: false), '\n')
      .replaceAll(RegExp(r'</(p|div|li|h[1-6])>', caseSensitive: false), '\n')
      .replaceAll(RegExp(r'<li[^>]*>', caseSensitive: false), '• ')
      .replaceAll(RegExp(r'<[^>]+>'), '')
      .replaceAll('&nbsp;', ' ')
      .replaceAll('&amp;', '&')
      .replaceAll('&lt;', '<')
      .replaceAll('&gt;', '>')
      .replaceAll('&quot;', '"')
      .replaceAll('&#039;', "'")
      .replaceAll(RegExp(r'\n[ \t]+'), '\n')
      .replaceAll(RegExp(r'\n{3,}'), '\n\n')
      .trim();
  return text;
}

class ClassFileAttachment {
  const ClassFileAttachment({
    required this.id,
    required this.name,
    this.extension,
    this.size,
  });

  final int id;
  final String name;
  final String? extension;
  final int? size;

  factory ClassFileAttachment.fromJson(Map<String, dynamic> json) =>
      ClassFileAttachment(
        id: int.tryParse('${json['id']}') ?? 0,
        name: json['name']?.toString().trim().isNotEmpty == true
            ? json['name'].toString()
            : 'Anexo',
        extension: json['extension']?.toString(),
        size: int.tryParse('${json['size']}'),
      );
}

class ClassFileVideo {
  const ClassFileVideo({
    required this.id,
    required this.title,
    required this.url,
  });

  final int id;
  final String title;
  final String url;

  factory ClassFileVideo.fromJson(Map<String, dynamic> json) => ClassFileVideo(
    id: int.tryParse('${json['id']}') ?? 0,
    title: json['title']?.toString().trim().isNotEmpty == true
        ? json['title'].toString()
        : 'Vídeo',
    url: json['url']?.toString().trim() ?? '',
  );
}

class ClassFileDetail {
  const ClassFileDetail({
    required this.id,
    required this.title,
    required this.description,
    required this.subjectName,
    required this.teacherName,
    required this.attachments,
    required this.videos,
    this.createdAt,
  });

  final int id;
  final String title;
  final String description;
  final String subjectName;
  final String teacherName;
  final List<ClassFileAttachment> attachments;
  final List<ClassFileVideo> videos;
  final DateTime? createdAt;

  factory ClassFileDetail.fromJson(Map<String, dynamic> json) {
    final attachments = json['attachments'];
    final videos = json['videos'];
    return ClassFileDetail(
      id: int.tryParse('${json['id']}') ?? 0,
      title: json['title']?.toString().trim().isNotEmpty == true
          ? json['title'].toString()
          : 'Arquivo',
      description: plainTextFromHtml(json['description']?.toString()),
      subjectName: json['subject_name']?.toString().trim() ?? '',
      teacherName: json['teacher_name']?.toString().trim() ?? '',
      createdAt: DateTime.tryParse(json['created_at']?.toString() ?? ''),
      attachments: attachments is List
          ? attachments
                .whereType<Map>()
                .map(
                  (item) => ClassFileAttachment.fromJson(
                    item.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .toList()
          : const [],
      videos: videos is List
          ? videos
                .whereType<Map>()
                .map(
                  (item) => ClassFileVideo.fromJson(
                    item.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .where((item) => item.url.isNotEmpty)
                .toList()
          : const [],
    );
  }
}
