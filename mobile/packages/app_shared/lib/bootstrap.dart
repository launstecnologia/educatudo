import 'core/config/local_product_keys.dart';
import 'core/config/product_config.dart';

Future<void> bootstrap(ProductConfig product) async {
  await LocalProductKeys.install(product);
  // Firebase e inicializado sob demanda. Assim builds locais continuam
  // funcionando enquanto google-services.json ainda nao foi fornecido.
}
