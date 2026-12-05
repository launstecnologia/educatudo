import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/app_api_client.dart';
import '../../vinculos/domain/vinculo.dart';
import '../domain/school_brand.dart';
import '../domain/school_link_intent.dart';

final schoolDiscoveryRepositoryProvider = Provider<SchoolDiscoveryRepository>(
  (ref) => SchoolDiscoveryRepository(ref.read(globalDioProvider)),
);

/// `GET /schools/resolve` e `POST /schools/link` (API central).
///
/// CPF e senha do responsável na escola só trafegam nesta chamada para o
/// servidor validar o vínculo; o app não persiste nenhum dos dois.
class SchoolDiscoveryRepository {
  const SchoolDiscoveryRepository(this._dio);
  final Dio _dio;

  Future<SchoolBrand> resolve(SchoolLinkIntent intent) async {
    try {
      final response = await _dio
          .get<Map<String, dynamic>>(
            '/schools/resolve',
            queryParameters: {
              if (intent.code != null) 'code': intent.code,
              if (intent.inviteToken != null) 'invite': intent.inviteToken,
            },
          )
          .timeout(const Duration(seconds: 12));
      final data = response.data!['data'] as Map<String, dynamic>;
      final brand = SchoolBrand.fromJson(data);
      // Código vindo só do convite: o servidor devolve o código da escola.
      return brand.code.isEmpty && intent.code != null
          ? SchoolBrand(
              code: intent.code!,
              name: brand.name,
              logoUrl: brand.logoUrl,
              palette: brand.palette,
              linkMethods: brand.linkMethods,
            )
          : brand;
    } on DioException catch (error) {
      throw mapDioException(error);
    } on TimeoutException {
      throw const ApiException(
        'A busca da escola demorou demais. Verifique a conexão e tente de novo.',
        code: 'timeout',
      );
    }
  }

  Future<Vinculo> linkWithCredentials({
    required String code,
    required String cpf,
    required String password,
  }) => _link({
    'code': code,
    'method': 'credentials',
    'cpf': cpf.replaceAll(RegExp(r'\D'), ''),
    'password': password,
  });

  Future<Vinculo> linkWithInvite({String? code, required String inviteToken}) =>
      _link({'code': ?code, 'method': 'invite', 'invite_token': inviteToken});

  Future<Vinculo> _link(Map<String, dynamic> body) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        '/schools/link',
        data: body,
      );
      final data = response.data!['data'] as Map<String, dynamic>;
      final nested = data['vinculo'];
      return Vinculo.fromJson(nested is Map<String, dynamic> ? nested : data);
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }
}
