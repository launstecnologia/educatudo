import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/app_api_client.dart';
import '../domain/global_user.dart';

final globalAuthRepositoryProvider = Provider<GlobalAuthRepository>(
  (ref) => GlobalAuthRepository(ref.read(globalDioProvider)),
);

/// `POST/GET /api/app/v1/auth/*` e `/me` (conta global).
class GlobalAuthRepository {
  const GlobalAuthRepository(this._dio);
  final Dio _dio;

  Future<GlobalAuthResult> login(String email, String password) => _session(
    '/auth/login',
    {'email': email.trim().toLowerCase(), 'password': password},
  );

  /// Quem já é responsável na escola: código + CPF + senha do portal.
  /// Cria a conta App Educa se ainda não existir e já vincula a escola.
  Future<GlobalAuthResult> loginWithSchool({
    required String code,
    required String cpf,
    required String password,
    String? email,
    bool acceptedTerms = true,
  }) => _session('/auth/entrar-escola', {
    'code': code.trim().toUpperCase(),
    'cpf': cpf.replaceAll(RegExp(r'\D'), ''),
    'password': password,
    'accepted_terms': acceptedTerms,
    if (email != null && email.trim().isNotEmpty)
      'email': email.trim().toLowerCase(),
  });

  /// Convite (QR/link/código): abre sessão + vínculo sem cadastro manual.
  Future<GlobalAuthResult> loginWithInvite({
    required String inviteToken,
    String? email,
    bool acceptedTerms = true,
  }) => _session('/auth/entrar-convite', {
    'invite_token': inviteToken.trim(),
    'accepted_terms': acceptedTerms,
    if (email != null && email.trim().isNotEmpty)
      'email': email.trim().toLowerCase(),
  });

  /// Pode voltar sem token quando o servidor exige confirmar o e-mail antes.
  Future<GlobalAuthResult> register({
    required String name,
    required String email,
    required String password,
  }) => _session('/auth/register', {
    'name': name.trim(),
    'email': email.trim().toLowerCase(),
    'password': password,
    'password_confirmation': password,
    'accepted_terms': true,
  });

  Future<void> recover(String email) async {
    try {
      await _dio.post<dynamic>(
        '/auth/recover',
        data: {'email': email.trim().toLowerCase()},
      );
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<GlobalUser> me() async {
    try {
      final response = await _dio.get<Map<String, dynamic>>('/me');
      final data = response.data!['data'] as Map<String, dynamic>;
      return GlobalUser.fromJson(_userMap(data));
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<void> logout(String? refreshToken) async {
    try {
      await _dio.post<dynamic>(
        '/auth/logout',
        data: {'refresh_token': ?refreshToken},
      );
    } on DioException {
      // Logout local não depende do servidor.
    }
  }

  Future<GlobalAuthResult> _session(
    String path,
    Map<String, dynamic> body,
  ) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(path, data: body);
      final data = response.data!['data'] as Map<String, dynamic>;
      final rawUser = data['user'];
      return GlobalAuthResult(
        accessToken: data['access_token'] as String?,
        refreshToken: data['refresh_token'] as String?,
        user: rawUser is Map<String, dynamic>
            ? GlobalUser.fromJson(rawUser)
            : null,
      );
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Map<String, dynamic> _userMap(Map<String, dynamic> data) {
    final nested = data['user'];
    return nested is Map<String, dynamic> ? nested : data;
  }
}
