import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../domain/student_card.dart';

final studentCardRepositoryProvider = Provider(
  (ref) => StudentCardRepository(ref.read(dioProvider)),
);

final studentCardProvider = FutureProvider.family<StudentCard?, int>(
  (ref, studentId) => ref.read(studentCardRepositoryProvider).load(studentId),
);

class StudentCardRepository {
  const StudentCardRepository(this._dio);

  final Dio _dio;

  Future<StudentCard?> load(int studentId) async {
    try {
      final response = await _dio.get<dynamic>('/students/$studentId/student-card');
      final raw = response.data is Map ? response.data['data'] : null;
      if (raw is! Map) return null;
      return StudentCard.fromJson(raw.map((key, value) => MapEntry('$key', value)));
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }
}
