import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/network/api_client.dart';
import '../domain/access_event.dart';
import '../domain/subject_absence.dart';

final attendanceRepositoryProvider = Provider(
  (ref) => AttendanceRepository(ref.read(dioProvider)),
);
final accessHistoryProvider = FutureProvider.family<AccessHistory, int>(
  (ref, id) => ref.read(attendanceRepositoryProvider).list(id),
);
final absencesProvider = FutureProvider.family<List<SubjectAbsence>, int>(
  (ref, id) => ref.read(attendanceRepositoryProvider).absences(id),
);

class AttendanceRepository {
  const AttendanceRepository(this._dio);
  final Dio _dio;
  Future<AccessHistory> list(int studentId) async {
    final response = await _dio.get<dynamic>(
      '/students/$studentId/access-events',
      options: Options(
        sendTimeout: const Duration(seconds: 10),
        receiveTimeout: const Duration(seconds: 10),
      ),
    );
    final raw = response.data is Map ? response.data['data'] : response.data;
    return AccessHistory.fromJson(
      (raw as Map).map((k, v) => MapEntry('$k', v)),
    );
  }

  Future<List<SubjectAbsence>> absences(int studentId) async {
    final response = await _dio.get<dynamic>(
      '/students/$studentId/absences',
      options: Options(
        sendTimeout: const Duration(seconds: 10),
        receiveTimeout: const Duration(seconds: 10),
      ),
    );
    final raw = response.data is Map ? response.data['data'] : null;
    if (raw is! List) return const [];
    return raw
        .whereType<Map>()
        .map(
          (item) => SubjectAbsence.fromJson(
            item.map((key, value) => MapEntry('$key', value)),
          ),
        )
        .toList();
  }
}
