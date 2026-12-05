import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../core/config/app_config.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/widgets/family_header.dart';
import '../../students/data/students_repository.dart';
import '../data/educaclub_repository.dart';
import '../domain/educaclub_post.dart';

class EducaClubPage extends ConsumerStatefulWidget {
  const EducaClubPage({super.key});

  @override
  ConsumerState<EducaClubPage> createState() => _EducaClubPageState();
}

class _EducaClubPageState extends ConsumerState<EducaClubPage> {
  final _scroll = ScrollController();
  final List<EducaClubPost> _posts = [];
  List<EducaClubStory> _stories = const [];
  List<EducaClubAlbum> _albums = const [];
  int? _alunoId;
  String? _cursor;
  bool _loading = true;
  bool _loadingMore = false;
  bool _end = false;
  String? _error;
  final Map<int, int> _reacaoSeq = {};

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_onScroll);
    Future.microtask(_reload);
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (_end || _loading || _loadingMore) return;
    if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 280) {
      _loadMore();
    }
  }

  Future<void> _reload() async {
    setState(() {
      _loading = true;
      _error = null;
      _end = false;
      _cursor = null;
      _posts.clear();
    });
    await _loadMore(reset: true);
  }

  Future<void> _loadMore({bool reset = false}) async {
    if (_loadingMore || (_end && !reset)) return;
    setState(() => _loadingMore = true);
    try {
      final repo = ref.read(educaClubRepositoryProvider);
      var stories = const <EducaClubStory>[];
      var albums = const <EducaClubAlbum>[];
      if (reset) {
        try {
          stories = await repo.stories();
        } catch (_) {}
        try {
          albums = await repo.albums();
        } catch (_) {}
      }
      final page = await repo.feed(
            alunoId: _alunoId,
            cursor: reset ? null : _cursor,
          );
      if (!mounted) return;
      setState(() {
        if (reset) {
          _stories = stories;
          _albums = albums;
        }
        _posts.addAll(page.posts);
        _cursor = page.nextCursor;
        _end = page.nextCursor == null;
        _loading = false;
        _loadingMore = false;
        _error = null;
      });
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _loadingMore = false;
        _error = error.message;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _loadingMore = false;
        _error = 'Não foi possível carregar o feed.';
      });
    }
  }

  void _trocarPost(EducaClubPost post) {
    final indice = _posts.indexWhere((item) => item.id == post.id);
    if (indice < 0 || !mounted) return;
    setState(() => _posts[indice] = post);
  }

  Future<void> _reagir(EducaClubPost post, String tipo) async {
    final seq = (_reacaoSeq[post.id] ?? 0) + 1;
    _reacaoSeq[post.id] = seq;
    _trocarPost(post.aplicarReacao(tipo));
    try {
      final repo = ref.read(educaClubRepositoryProvider);
      if (post.myReaction == tipo) {
        await repo.removerReacao(post.id);
      } else {
        await repo.reagir(post.id, tipo);
      }
    } on ApiException catch (error) {
      if (_reacaoSeq[post.id] != seq || !mounted) return;
      _trocarPost(post);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  @override
  Widget build(BuildContext context) {
    final students = ref.watch(studentsProvider);
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'EducaClub',
        subtitle: 'Atividades da turma',
        showBack: false,
      ),
      body: Column(
        children: [
          students.maybeWhen(
            data: (items) => items.length < 2
                ? const SizedBox.shrink()
                : SizedBox(
                    height: 52,
                    child: ListView(
                      scrollDirection: Axis.horizontal,
                      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                      children: [
                        _Filtro(
                          label: 'Todos',
                          selected: _alunoId == null,
                          onTap: () {
                            setState(() => _alunoId = null);
                            _reload();
                          },
                        ),
                        for (final student in items)
                          _Filtro(
                            label: student.name.split(' ').first,
                            selected: _alunoId == student.id,
                            onTap: () {
                              setState(() => _alunoId = student.id);
                              _reload();
                            },
                          ),
                      ],
                    ),
                  ),
            orElse: () => const SizedBox.shrink(),
          ),
          if (_stories.isNotEmpty)
            SizedBox(
              height: 92,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 16),
                children: [
                  for (final story in _stories)
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ActionChip(
                        label: Text(story.authorName),
                        onPressed: () async {
                          await ref.read(educaClubRepositoryProvider).verStory(story.id);
                          if (!context.mounted) return;
                          showDialog<void>(
                            context: context,
                            builder: (context) => AlertDialog(
                              title: Text(story.authorName),
                              content: story.mediaType == 'video'
                                  ? const Text('Vídeo da turma. Abra no site para assistir.')
                                  : _Foto(id: story.mediaId),
                            ),
                          );
                        },
                      ),
                    ),
                ],
              ),
            ),
          Expanded(child: _corpo()),
          if (_albums.isNotEmpty)
            SizedBox(
              height: 56,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                children: [
                  for (final album in _albums)
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ActionChip(
                      label: Text(album.title),
                      onPressed: () {
                        showDialog<void>(
                          context: context,
                          builder: (context) => AlertDialog(
                            title: Text(album.title),
                            content: SingleChildScrollView(
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  for (final media in album.media)
                                    media.type == 'video'
                                        ? const Padding(
                                            padding: EdgeInsets.all(12),
                                            child: Text('Vídeo da turma'),
                                          )
                                        : _Foto(id: media.id),
                                ],
                              ),
                            ),
                          ),
                        );
                      },
                    ),
                    ),
                ],
              ),
            ),
        ],
      ),
    );
  }

  Widget _corpo() {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_error != null && _posts.isEmpty) {
      return _Mensagem(
        texto: _error!,
        acao: 'Tentar de novo',
        onTap: _reload,
      );
    }
    if (_posts.isEmpty) {
      return const _Mensagem(
        texto: 'Nenhuma atividade publicada para os seus filhos.',
      );
    }
    return RefreshIndicator(
      onRefresh: _reload,
      child: ListView.separated(
        controller: _scroll,
        padding: const EdgeInsets.only(bottom: 24),
        itemCount: _posts.length + (_loadingMore ? 1 : 0),
        separatorBuilder: (_, _) => const SizedBox(height: 8),
        itemBuilder: (context, index) {
          if (index >= _posts.length) {
            return const Padding(
              padding: EdgeInsets.all(16),
              child: Center(child: CircularProgressIndicator()),
            );
          }
          return _Cartao(
            post: _posts[index],
            onReagir: (tipo) => _reagir(_posts[index], tipo),
            onComentou: () {
              final atual = _posts[index];
              _trocarPost(atual.copyWith(commentsCount: atual.commentsCount + 1));
            },
          );
        },
      ),
    );
  }
}

class _Filtro extends StatelessWidget {
  const _Filtro({
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(label),
        selected: selected,
        onSelected: (_) => onTap(),
      ),
    );
  }
}

class _Mensagem extends StatelessWidget {
  const _Mensagem({required this.texto, this.acao, this.onTap});

  final String texto;
  final String? acao;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(texto, textAlign: TextAlign.center),
            if (acao != null) ...[
              const SizedBox(height: 12),
              FilledButton(onPressed: onTap, child: Text(acao!)),
            ],
          ],
        ),
      ),
    );
  }
}

class _Cartao extends ConsumerWidget {
  const _Cartao({required this.post, required this.onReagir, required this.onComentou});

  final EducaClubPost post;
  final void Function(String tipo) onReagir;
  final VoidCallback onComentou;

  Future<void> _comentar(BuildContext context, WidgetRef ref) async {
    final texto = TextEditingController();
    final existentes = await ref.read(educaClubRepositoryProvider).comentarios(post.id);
    if (!context.mounted) return;
    final enviar = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (context) => Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: SafeArea(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const SizedBox(height: 8),
              const Center(child: Text('Comentários', style: TextStyle(fontWeight: FontWeight.w800))),
              const Divider(),
              Flexible(
                child: ListView(
                  shrinkWrap: true,
                  children: [
                    for (final linha in existentes)
                      Padding(
                        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                        child: Text(linha),
                      ),
                    if (existentes.isEmpty)
                      const Padding(
                        padding: EdgeInsets.all(16),
                        child: Text('Seja o primeiro a comentar.'),
                      ),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                child: Row(
                  children: [
                    Expanded(child: TextField(controller: texto, maxLength: 1000, decoration: const InputDecoration(hintText: 'Adicione um comentário...', counterText: ''))),
                    IconButton(
                      onPressed: () => Navigator.pop(context, true),
                      icon: const Icon(Icons.send),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
    if (enviar == true && texto.text.trim().isNotEmpty) {
      try {
        await ref.read(educaClubRepositoryProvider).comentar(post.id, texto.text.trim());
        onComentou();
      } on ApiException catch (error) {
        if (context.mounted) {
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.message)));
        }
      }
    }
    texto.dispose();
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final quando = DateTime.tryParse(post.publishedAt ?? '');
    final hora = quando == null ? '' : DateFormat('dd/MM/yyyy').format(quando.toLocal());
    final local = post.studentClasses.isNotEmpty
        ? post.studentClasses.first
        : post.classes.join(' · ');
    final curtidas = post.reactions.values.fold<int>(0, (soma, valor) => soma + valor);
    final inicial = post.authorName.isEmpty ? 'E' : post.authorName.substring(0, 1).toUpperCase();
    return ColoredBox(
      color: Colors.white,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
            child: Row(
              children: [
                _FotoAutor(nome: post.authorName, foto: post.authorPhoto, inicial: inicial),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(post.authorName, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                      if (local.isNotEmpty)
                        Text(local, style: const TextStyle(color: Color(0xFF64748B), fontSize: 12)),
                    ],
                  ),
                ),
              ],
            ),
          ),
          if (post.media.isNotEmpty)
            GestureDetector(
              onDoubleTap: post.reactionsOpen ? () => onReagir('curtir') : null,
              child: _Carrossel(media: post.media),
            ),
          if (post.reactionsOpen || post.commentsOpen)
            Padding(
              padding: const EdgeInsets.fromLTRB(4, 2, 8, 0),
              child: Row(
                children: [
                  if (post.reactionsOpen)
                    for (final tipo in const ['curtir', 'amei', 'parabens', 'incrivel'])
                      IconButton(
                        visualDensity: VisualDensity.compact,
                        tooltip: _rotulo(tipo),
                        onPressed: () => onReagir(tipo),
                        icon: Icon(
                          _icone(tipo, post.myReaction == tipo),
                          size: 26,
                          color: post.myReaction == tipo ? const Color(0xFFED4956) : const Color(0xFF111827),
                        ),
                      ),
                  if (post.commentsOpen)
                    IconButton(
                      visualDensity: VisualDensity.compact,
                      tooltip: 'Comentar',
                      onPressed: () => _comentar(context, ref),
                      icon: const Icon(Icons.chat_bubble_outline, size: 26, color: Color(0xFF111827)),
                    ),
                ],
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 0, 14, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (curtidas > 0)
                  Text(
                    curtidas == 1 ? '1 curtida' : '$curtidas curtidas',
                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                  ),
                if ((post.title ?? '').isNotEmpty || post.text.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  _Legenda(autor: post.authorName, titulo: post.title ?? '', texto: post.text),
                ],
                if (post.commentsOpen && post.commentsCount > 0)
                  GestureDetector(
                    onTap: () => _comentar(context, ref),
                    child: Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(
                        post.commentsCount == 1 ? 'Ver o comentário' : 'Ver todos os ${post.commentsCount} comentários',
                        style: const TextStyle(color: Color(0xFF64748B), fontSize: 14),
                      ),
                    ),
                  ),
                if (hora.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: Text(hora, style: const TextStyle(color: Color(0xFF94A3B8), fontSize: 11)),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _FotoAutor extends StatelessWidget {
  const _FotoAutor({required this.nome, required this.inicial, this.foto});

  final String nome;
  final String inicial;
  final String? foto;

  @override
  Widget build(BuildContext context) {
    final fallback = CircleAvatar(
      radius: 16,
      backgroundColor: const Color(0xFF0F766E),
      child: Text(inicial, style: const TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w700)),
    );
    final url = _url(foto);
    if (url == null) return fallback;
    return Semantics(
      label: nome,
      child: ClipOval(
        child: Image.network(
          url,
          width: 32,
          height: 32,
          fit: BoxFit.cover,
          errorBuilder: (_, _, _) => fallback,
          loadingBuilder: (context, child, progress) => progress == null ? child : fallback,
        ),
      ),
    );
  }

  String? _url(String? raw) {
    final valor = raw?.trim() ?? '';
    if (valor.isEmpty) return null;
    if (valor.startsWith('http://') || valor.startsWith('https://')) return valor;
    final origem = AppConfig.apiOrigin.endsWith('/')
        ? AppConfig.apiOrigin.substring(0, AppConfig.apiOrigin.length - 1)
        : AppConfig.apiOrigin;
    if (valor.startsWith('/')) return '$origem$valor';
    return '$origem/$valor';
  }
}

class _Legenda extends StatefulWidget {
  const _Legenda({required this.autor, required this.titulo, required this.texto});

  final String autor;
  final String titulo;
  final String texto;

  @override
  State<_Legenda> createState() => _LegendaState();
}

class _LegendaState extends State<_Legenda> {
  bool _aberto = false;

  @override
  Widget build(BuildContext context) {
    final corpo = [widget.titulo, widget.texto].where((parte) => parte.trim().isNotEmpty).join(' ');
    final longo = corpo.length > 90;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text.rich(
          TextSpan(
            children: [
              TextSpan(text: widget.autor, style: const TextStyle(fontWeight: FontWeight.w700)),
              TextSpan(text: ' $corpo'),
            ],
          ),
          maxLines: _aberto ? null : 2,
          overflow: _aberto ? TextOverflow.visible : TextOverflow.ellipsis,
        ),
        if (longo)
          GestureDetector(
            onTap: () => setState(() => _aberto = !_aberto),
            child: Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Text(_aberto ? 'menos' : 'mais', style: const TextStyle(color: Color(0xFF64748B))),
            ),
          ),
      ],
    );
  }
}

String _rotulo(String tipo) {
  return switch (tipo) {
    'amei' => 'Amei',
    'parabens' => 'Parabéns',
    'incrivel' => 'Incrível',
    _ => 'Curtir',
  };
}

IconData _icone(String tipo, bool ativo) {
  return switch (tipo) {
    'amei' => ativo ? Icons.volunteer_activism : Icons.volunteer_activism_outlined,
    'parabens' => ativo ? Icons.emoji_events : Icons.emoji_events_outlined,
    'incrivel' => Icons.auto_awesome,
    _ => ativo ? Icons.favorite : Icons.favorite_border,
  };
}

class _Carrossel extends StatefulWidget {
  const _Carrossel({required this.media});

  final List<EducaClubMedia> media;

  @override
  State<_Carrossel> createState() => _CarrosselState();
}

class _CarrosselState extends State<_Carrossel> {
  final _pagina = PageController();
  int _indice = 0;

  @override
  void dispose() {
    _pagina.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final lado = MediaQuery.sizeOf(context).width;
    return SizedBox(
      height: lado,
      child: Stack(
        children: [
          PageView(
            controller: _pagina,
            onPageChanged: (indice) => setState(() => _indice = indice),
            children: [
              for (final media in widget.media)
                media.type == 'video'
                    ? const ColoredBox(
                        color: Color(0xFF0F172A),
                        child: Center(
                          child: Text('Vídeo da turma', style: TextStyle(color: Colors.white)),
                        ),
                      )
                    : _Foto(id: media.id, altura: lado),
            ],
          ),
          if (widget.media.length > 1)
            Positioned(
              top: 12,
              right: 12,
              child: DecoratedBox(
                decoration: BoxDecoration(
                  color: const Color(0xB80F172A),
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  child: Text(
                    '${_indice + 1} / ${widget.media.length}',
                    style: const TextStyle(color: Colors.white, fontSize: 12),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _Foto extends ConsumerWidget {
  const _Foto({required this.id, this.altura = 220});

  final int id;
  final double altura;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final foto = ref.watch(educaClubMediaProvider(id));
    final larguraTela = MediaQuery.sizeOf(context).width;
    final pixels = (larguraTela * MediaQuery.devicePixelRatioOf(context)).round();
    return foto.when(
      data: (bytes) => Image.memory(
        bytes,
        width: double.infinity,
        height: altura,
        fit: BoxFit.cover,
        gaplessPlayback: true,
        cacheWidth: pixels > 0 ? pixels : null,
      ),
      loading: () => ColoredBox(
        color: const Color(0xFFE8EEF6),
        child: SizedBox(
          width: double.infinity,
          height: altura,
          child: const Center(
            child: SizedBox(
              width: 22,
              height: 22,
              child: CircularProgressIndicator(strokeWidth: 2),
            ),
          ),
        ),
      ),
      error: (_, _) => ColoredBox(
        color: const Color(0xFFE8EEF6),
        child: SizedBox(
          width: double.infinity,
          height: altura,
          child: const Center(child: Icon(Icons.broken_image_outlined)),
        ),
      ),
    );
  }
}
