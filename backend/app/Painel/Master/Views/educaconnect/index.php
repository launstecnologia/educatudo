<section class="bg-white rounded-xl shadow p-6">
<h1 class="text-xl font-semibold">EducaConnect · operação</h1>
<h2 class="mt-4 font-semibold">Fila de webhooks</h2>
<?php if (!$fila): ?><p>Nenhum evento recebido.</p><?php endif ?>
<?php foreach ($fila as $item): ?><p><?= htmlspecialchars($item['estado']) ?> · <?= (int) $item['quantidade'] ?> · <?= htmlspecialchars($item['mais_antigo']) ?> UTC</p><?php endforeach ?>
<h2 class="mt-4 font-semibold">Números por escola</h2>
<?php foreach ($escolas as $escola): ?>
<form method="post" action="<?= URL ?>/master/educaconnect/quota" class="flex gap-3 items-center mt-3">
<input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>"><input type="hidden" name="escola" value="<?= (int) $escola['id'] ?>">
<span><?= htmlspecialchars($escola['nome']) ?> · <?= (int) $escola['ativos'] ?> ativos</span>
<label>Limite <input type="number" min="0" max="10000" name="limite" value="<?= (int) $escola['limite'] ?>" required></label><button>Salvar</button>
</form><?php endforeach ?>
</section>
