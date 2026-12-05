class StudentCard {
  const StudentCard({
    required this.id,
    required this.name,
    required this.registration,
    required this.className,
    required this.photoUrl,
    required this.schoolName,
    required this.logoUrl,
    required this.barColor,
    required this.code,
    required this.validUntil,
    required this.issuedAt,
    required this.status,
    required this.validationUrl,
  });

  final int id;
  final String name;
  final String registration;
  final String className;
  final String photoUrl;
  final String schoolName;
  final String logoUrl;
  final String barColor;
  final String code;
  final String validUntil;
  final String issuedAt;
  final String status;
  final String validationUrl;

  factory StudentCard.fromJson(Map<String, dynamic> json) => StudentCard(
    id: int.tryParse('${json['id']}') ?? 0,
    name: json['name']?.toString() ?? '',
    registration: json['registration']?.toString() ?? '',
    className: json['class_name']?.toString() ?? '',
    photoUrl: json['photo_url']?.toString() ?? '',
    schoolName: json['school_name']?.toString() ?? '',
    logoUrl: json['logo_url']?.toString() ?? '',
    barColor: json['bar_color']?.toString() ?? '#1649D8',
    code: json['code']?.toString() ?? '',
    validUntil: json['valid_until']?.toString() ?? '',
    issuedAt: json['issued_at']?.toString() ?? '',
    status: json['status']?.toString() ?? '',
    validationUrl: json['validation_url']?.toString() ?? '',
  );
}
