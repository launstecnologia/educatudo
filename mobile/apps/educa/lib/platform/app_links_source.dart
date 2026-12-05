import 'package:app_links/app_links.dart';
import 'package:app_shared/app_shared.dart';

/// Deep links do App Educa via `app_links`:
/// `educa://vincular/escola/CODE` e `https://app.educatudo.com/vincular/escola/CODE`.
class AppLinksDeepLinkSource implements DeepLinkSource {
  AppLinksDeepLinkSource([AppLinks? appLinks])
    : _appLinks = appLinks ?? AppLinks();

  final AppLinks _appLinks;

  @override
  Future<Uri?> initialLink() async {
    try {
      return await _appLinks.getInitialLink();
    } catch (_) {
      return null;
    }
  }

  @override
  Stream<Uri> get links => _appLinks.uriLinkStream;
}
