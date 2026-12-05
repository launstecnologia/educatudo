import '../../school_discovery/domain/school_brand.dart';
import '../../students/domain/student.dart';

/// Ligação entre a conta global e uma escola. O [id] (UUID) vai no `X-Vinculo`.
class Vinculo {
  const Vinculo({
    required this.id,
    required this.school,
    this.students = const [],
    this.relationship,
  });

  final String id;
  final SchoolBrand school;
  final List<Student> students;
  final String? relationship;

  factory Vinculo.fromJson(Map<String, dynamic> json) {
    final students = <Student>[];
    final raw = json['students'] ?? json['alunos'];
    if (raw is List) {
      for (final item in raw) {
        if (item is! Map<String, dynamic>) continue;
        try {
          students.add(Student.fromJson(item));
        } catch (_) {
          // Aluno malformado não derruba a lista inteira.
        }
      }
    }
    final school = json['school'] ?? json['escola'];
    return Vinculo(
      id: '${json['id']}',
      school: SchoolBrand.fromJson(
        school is Map<String, dynamic> ? school : const {},
      ),
      students: students,
      relationship: json['relationship'] as String?,
    );
  }
}
