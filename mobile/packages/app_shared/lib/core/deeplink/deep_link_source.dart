import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Fonte de deep links. O app Educa injeta uma implementação com `app_links`;
/// o shared não depende do plugin (o white label não carrega esse código nativo).
abstract interface class DeepLinkSource {
  Future<Uri?> initialLink();
  Stream<Uri> get links;
}

class NoopDeepLinkSource implements DeepLinkSource {
  const NoopDeepLinkSource();

  @override
  Future<Uri?> initialLink() async => null;

  @override
  Stream<Uri> get links => const Stream<Uri>.empty();
}

final deepLinkSourceProvider = Provider<DeepLinkSource>(
  (_) => const NoopDeepLinkSource(),
);
