import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:mask_text_input_formatter/mask_text_input_formatter.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/product_theme.dart';
import '../../global_auth/presentation/global_auth_controller.dart';
import '../../vinculos/presentation/educa_context_controller.dart';
import '../../vinculos/presentation/widgets/school_logo_avatar.dart';
import '../data/school_discovery_repository.dart';
import '../domain/school_brand.dart';
import '../domain/school_link_intent.dart';
import 'pending_link_intent.dart';
import 'school_qr_scanner.dart';

final _resolvedSchoolProvider = FutureProvider.autoDispose
    .family<SchoolBrand, SchoolLinkIntent>(
      (ref, intent) =>
          ref.read(schoolDiscoveryRepositoryProvider).resolve(intent),
    );

/// Mostra a marca da escola resolvida e conclui o vínculo
/// (CPF + senha do responsável na escola, ou convite).
class SchoolLinkPage extends ConsumerStatefulWidget {
  const SchoolLinkPage({this.code, this.inviteToken, super.key});

  final String? code;
  final String? inviteToken;

  @override
  ConsumerState<SchoolLinkPage> createState() => _SchoolLinkPageState();
}

class _SchoolLinkPageState extends ConsumerState<SchoolLinkPage> {
  final _formKey = GlobalKey<FormState>();
  final _cpf = TextEditingController();
  final _password = TextEditingController();
  final _email = TextEditingController();
  final _inviteCode = TextEditingController();
  final _cpfMask = MaskTextInputFormatter(
    mask: '###.###.###-##',
    filter: {'#': RegExp(r'[0-9]')},
  );
  SchoolLinkMethod? _method;
  bool _hide = true;
  bool _loading = false;
  bool _askEmail = false;
  String? _error;

  SchoolLinkIntent? get _intent {
    if (widget.code == null && widget.inviteToken == null) return null;
    return SchoolLinkIntent(code: widget.code, inviteToken: widget.inviteToken);
  }

  @override
  void initState() {
    super.initState();
    // Intent consumido: não repete o fluxo no próximo login.
    Future.microtask(() {
      if (mounted) ref.read(pendingLinkIntentProvider.notifier).clear();
    });
  }

  @override
  void dispose() {
    _cpf.dispose();
    _password.dispose();
    _email.dispose();
    _inviteCode.dispose();
    super.dispose();
  }

  SchoolLinkMethod _effectiveMethod(SchoolBrand school) {
    final metodos = school.linkMethods;
    if (metodos.isEmpty) {
      return SchoolLinkMethod.invite;
    }
    final wanted =
        _method ??
        (widget.inviteToken != null ||
                !metodos.contains(SchoolLinkMethod.credentials)
            ? SchoolLinkMethod.invite
            : SchoolLinkMethod.credentials);
    return metodos.contains(wanted) ? wanted : metodos.first;
  }

  Future<void> _submit(SchoolBrand school) async {
    final method = _effectiveMethod(school);
    if (method == SchoolLinkMethod.credentials &&
        !_formKey.currentState!.validate()) {
      return;
    }
    final inviteToken =
        widget.inviteToken ??
        SchoolLinkIntent.extractInviteToken(_inviteCode.text);
    if (method == SchoolLinkMethod.invite &&
        (inviteToken == null || inviteToken.isEmpty)) {
      setState(
        () => _error =
            'Informe o código do convite, cole o link ou leia o QR Code.',
      );
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    final loggedIn = ref.read(globalAuthControllerProvider).value != null;
    try {
      if (!loggedIn && method == SchoolLinkMethod.invite) {
        // QR/código do convite abre a sessão e vincula — sem formulário de cadastro.
        final error = await ref
            .read(globalAuthControllerProvider.notifier)
            .loginWithInvite(
              inviteToken: inviteToken!,
              email: _askEmail ? _email.text.trim() : null,
            );
        if (!mounted) return;
        if (error != null) {
          final lower = error.toLowerCase();
          final precisaLoginApp =
              lower.contains('já tem conta') || lower.contains('entre com');
          if (precisaLoginApp) {
            final codigo = (widget.code ?? school.code).trim();
            ref.read(pendingLinkIntentProvider.notifier).set(
              SchoolLinkIntent(
                code: codigo.isEmpty ? null : codigo,
                inviteToken: inviteToken,
              ),
            );
            setState(() => _loading = false);
            context.push('/login');
            return;
          }
          setState(() {
            _loading = false;
            _error = error;
            if (lower.contains('e-mail') || lower.contains('email')) {
              _askEmail = true;
            }
          });
          return;
        }
      } else if (!loggedIn && method == SchoolLinkMethod.credentials) {
        // Fluxo principal: CPF+senha da escola cria/abre a conta App Educa.
        final error = await ref
            .read(globalAuthControllerProvider.notifier)
            .loginWithSchool(
              code: widget.code ?? school.code,
              cpf: _cpfMask.getUnmaskedText(),
              password: _password.text,
              email: _askEmail ? _email.text.trim() : null,
            );
        if (!mounted) return;
        if (error != null) {
          final lower = error.toLowerCase();
          setState(() {
            _loading = false;
            _error = error;
            if (lower.contains('e-mail') || lower.contains('email')) {
              _askEmail = true;
            }
          });
          return;
        }
      } else {
        final repo = ref.read(schoolDiscoveryRepositoryProvider);
        if (method == SchoolLinkMethod.invite) {
          await repo.linkWithInvite(
            code: widget.code ?? school.code,
            inviteToken: inviteToken!,
          );
        } else {
          await repo.linkWithCredentials(
            code: widget.code ?? school.code,
            cpf: _cpfMask.getUnmaskedText(),
            password: _password.text,
          );
        }
      }
      await ref.read(educaContextProvider.notifier).reload();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Vinculado a ${school.name}.')),
      );
      context.go('/students');
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error.message;
        if (error.code == 'email_required') {
          _askEmail = true;
        }
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final intent = _intent;
    if (intent == null) {
      return const Scaffold(
        body: Center(child: Text('Código da escola ausente.')),
      );
    }
    final resolved = ref.watch(_resolvedSchoolProvider(intent));
    return resolved.when(
      loading: () => Scaffold(
        appBar: AppBar(
          title: const Text('Vincular escola'),
          leading: BackButton(
            onPressed: () => context.canPop()
                ? context.pop()
                : context.go('/escolas/descobrir'),
          ),
        ),
        body: const Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              CircularProgressIndicator(),
              SizedBox(height: 16),
              Text('Buscando a escola…'),
            ],
          ),
        ),
      ),
      error: (error, _) => Scaffold(
        appBar: AppBar(
          title: const Text('Vincular escola'),
          leading: BackButton(
            onPressed: () => context.canPop()
                ? context.pop()
                : context.go('/escolas/descobrir'),
          ),
        ),
        body: _ResolveError(
          message: error is ApiException
              ? error.message
              : 'Não foi possível encontrar a escola.',
          onRetry: () => ref.invalidate(_resolvedSchoolProvider(intent)),
        ),
      ),
      data: (school) {
        // A partir daqui a UI usa a identidade da escola (cor/logo).
        final schoolTheme = school.palette?.applyTo(ProductTheme.appEduca);
        final themed = schoolTheme?.light ?? Theme.of(context);
        return Theme(
          data: themed,
          child: Scaffold(
            appBar: AppBar(
              title: const Text('Vincular escola'),
              foregroundColor: themed.colorScheme.primary,
              leading: BackButton(
                onPressed: () => context.canPop()
                    ? context.pop()
                    : context.go('/escolas/descobrir'),
              ),
            ),
            body: SafeArea(child: _buildBody(school)),
          ),
        );
      },
    );
  }

  Widget _buildBody(SchoolBrand school) {
    final method = _effectiveMethod(school);
    final both = school.linkMethods.length > 1;
    return ListView(
      padding: const EdgeInsets.all(24),
      children: [
        _SchoolBrandCard(school: school),
        const SizedBox(height: 24),
        if (_error != null)
          Container(
            key: const Key('schoolLinkError'),
            padding: const EdgeInsets.all(12),
            margin: const EdgeInsets.only(bottom: 14),
            decoration: BoxDecoration(
              color: const Color(0xFFFEF2F2),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Text(
              _error!,
              style: const TextStyle(color: Color(0xFF991B1B)),
            ),
          ),
        if (both) ...[
          SegmentedButton<SchoolLinkMethod>(
            segments: const [
              ButtonSegment(
                value: SchoolLinkMethod.credentials,
                label: Text('Meu CPF e senha'),
                icon: Icon(Icons.badge_outlined),
              ),
              ButtonSegment(
                value: SchoolLinkMethod.invite,
                label: Text('Convite'),
                icon: Icon(Icons.mail_outline),
              ),
            ],
            selected: {method},
            onSelectionChanged: (value) =>
                setState(() => _method = value.first),
          ),
          const SizedBox(height: 18),
        ],
        if (method == SchoolLinkMethod.credentials)
          _credentialsForm(school)
        else
          _inviteForm(school),
      ],
    );
  }

  Widget _credentialsForm(SchoolBrand school) => Form(
    key: _formKey,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Text(
          'Use o CPF e a senha que você já usa no portal da família desta escola.',
          style: TextStyle(fontSize: 14.5, height: 1.4),
        ),
        const SizedBox(height: 14),
        TextFormField(
          key: const Key('linkCpfField'),
          controller: _cpf,
          inputFormatters: [_cpfMask],
          keyboardType: TextInputType.number,
          textInputAction: TextInputAction.next,
          decoration: const InputDecoration(
            labelText: 'CPF do responsável',
            prefixIcon: Icon(Icons.badge_outlined),
          ),
          validator: (_) => _cpfMask.getUnmaskedText().length == 11
              ? null
              : 'Informe um CPF com 11 dígitos.',
        ),
        const SizedBox(height: 14),
        TextFormField(
          key: const Key('linkPasswordField'),
          controller: _password,
          obscureText: _hide,
          onFieldSubmitted: (_) => _submit(school),
          decoration: InputDecoration(
            labelText: 'Senha na escola',
            prefixIcon: const Icon(Icons.lock_outline),
            suffixIcon: IconButton(
              icon: Icon(
                _hide
                    ? Icons.visibility_outlined
                    : Icons.visibility_off_outlined,
              ),
              onPressed: () => setState(() => _hide = !_hide),
            ),
          ),
          validator: (value) =>
              (value == null || value.isEmpty) ? 'Informe a senha.' : null,
        ),
        if (_askEmail) ...[
          const SizedBox(height: 14),
          TextFormField(
            key: const Key('linkEmailField'),
            controller: _email,
            keyboardType: TextInputType.emailAddress,
            autocorrect: false,
            decoration: const InputDecoration(
              labelText: 'E-mail para a conta App Educa',
              prefixIcon: Icon(Icons.email_outlined),
            ),
            validator: (value) {
              final text = value?.trim() ?? '';
              if (!_askEmail) return null;
              return text.contains('@') ? null : 'Informe um e-mail válido.';
            },
          ),
        ],
        const SizedBox(height: 10),
        const Text(
          'A senha é a mesma do portal da família. Não fica salva no aparelho.',
          style: TextStyle(fontSize: 12.5, color: Color(0xFF64748B)),
        ),
        const SizedBox(height: 18),
        _submitButton(
          school,
          ref.watch(globalAuthControllerProvider).value == null
              ? 'Entrar e vincular'
              : 'Vincular',
        ),
      ],
    ),
  );

  Future<void> _scanInvite(SchoolBrand school) async {
    final builder = ref.read(schoolQrScannerBuilderProvider);
    if (builder == null) return;
    final raw = await Navigator.of(context).push<String>(
      MaterialPageRoute(builder: (_) => SchoolQrScanPage(builder: builder)),
    );
    if (!mounted || raw == null) return;
    final intent = SchoolLinkIntent.parse(raw);
    final token = intent?.inviteToken ?? SchoolLinkIntent.extractInviteToken(raw);
    if (token == null || token.isEmpty) {
      setState(
        () => _error =
            'Este QR Code não é de um convite do App Educa. Peça o QR do convite à escola.',
      );
      return;
    }
    setState(() {
      _error = null;
      _inviteCode.text = token;
    });
    await _submit(school);
  }

  Widget _inviteForm(SchoolBrand school) {
    final hasToken = widget.inviteToken != null;
    final canScan = ref.watch(schoolQrScannerBuilderProvider) != null;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          hasToken
              ? 'Você recebeu um convite de ${school.name}. Confirme para entrar e vincular.'
              : 'Cole o código do convite, o link enviado pela escola ou leia o QR Code.',
          style: const TextStyle(fontSize: 14.5, height: 1.4),
        ),
        if (!hasToken) ...[
          const SizedBox(height: 14),
          TextField(
            key: const Key('linkInviteField'),
            controller: _inviteCode,
            autocorrect: false,
            textInputAction: TextInputAction.done,
            onSubmitted: (_) => _submit(school),
            decoration: const InputDecoration(
              labelText: 'Código do convite',
              hintText: 'Cole o código ou o link',
              prefixIcon: Icon(Icons.vpn_key_outlined),
            ),
          ),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            key: const Key('linkInviteScanButton'),
            style: OutlinedButton.styleFrom(
              minimumSize: const Size.fromHeight(48),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(14),
              ),
            ),
            onPressed: (_loading || !canScan) ? null : () => _scanInvite(school),
            icon: const Icon(Icons.qr_code_scanner),
            label: Text(
              canScan ? 'Ler QR Code do convite' : 'Leitor de QR indisponível',
            ),
          ),
        ],
        if (_askEmail) ...[
          const SizedBox(height: 14),
          TextField(
            key: const Key('linkInviteEmailField'),
            controller: _email,
            keyboardType: TextInputType.emailAddress,
            autocorrect: false,
            decoration: const InputDecoration(
              labelText: 'Seu e-mail',
              helperText:
                  'A escola não tem e-mail neste cadastro. Usamos só para abrir seu acesso.',
              prefixIcon: Icon(Icons.email_outlined),
            ),
          ),
        ],
        const SizedBox(height: 18),
        _submitButton(school, 'Aceitar convite'),
      ],
    );
  }

  Widget _submitButton(SchoolBrand school, String label) => FilledButton(
    key: const Key('linkSubmitButton'),
    style: FilledButton.styleFrom(
      backgroundColor: school.palette?.primary ?? ProductTheme.appEduca.primary,
    ),
    onPressed: _loading ? null : () => _submit(school),
    child: _loading
        ? const SizedBox.square(
            dimension: 22,
            child: CircularProgressIndicator(
              strokeWidth: 2.4,
              color: Colors.white,
            ),
          )
        : Text(label),
  );
}

class _SchoolBrandCard extends StatelessWidget {
  const _SchoolBrandCard({required this.school});

  final SchoolBrand school;

  @override
  Widget build(BuildContext context) {
    final logo = school.logoUrl;
    return Center(
      key: const Key('schoolBrandCard'),
      child: Semantics(
        label: school.name,
        // Logos de escola costumam ser horizontais: área larga, não quadrado pequeno.
        child: logo == null
            ? SchoolLogoAvatar(school: school, size: 128)
            : ConstrainedBox(
                constraints: const BoxConstraints(
                  maxWidth: 320,
                  maxHeight: 140,
                ),
                child: Image.network(
                  logo,
                  height: 140,
                  fit: BoxFit.contain,
                  errorBuilder: (_, _, _) =>
                      SchoolLogoAvatar(school: school, size: 128),
                  loadingBuilder: (context, child, progress) => progress == null
                      ? child
                      : SchoolLogoAvatar(school: school, size: 128),
                ),
              ),
      ),
    );
  }
}

class _ResolveError extends StatelessWidget {
  const _ResolveError({required this.message, required this.onRetry});

  final String message;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.search_off, size: 56),
          const SizedBox(height: 16),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 16),
          FilledButton.tonal(
            onPressed: onRetry,
            child: const Text('Tentar novamente'),
          ),
          TextButton(
            onPressed: () => context.go('/escolas/descobrir'),
            child: const Text('Informar outro código'),
          ),
        ],
      ),
    ),
  );
}
