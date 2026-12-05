import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/config/product_config.dart';
import 'router.dart';

class PaisApp extends ConsumerWidget {
  const PaisApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final product = ref.watch(productConfigProvider);
    return MaterialApp.router(
      title: product.appName,
      debugShowCheckedModeBanner: false,
      theme: product.theme.light,
      routerConfig: ref.watch(routerProvider),
    );
  }
}
