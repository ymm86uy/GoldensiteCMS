<p class="nx-note">Hasta <?= (int)$collection['limit'] ?> elementos. Puedes guardar un borrador incompleto; completa o vacía cada elemento antes de publicar.</p>
<?php for ($i=0;$i<$collection['limit'];$i++): ?><details class="gs-item-editor" <?= $i===0?'open':'' ?>><summary><?= $e($sectionLabels[$section]) ?> · <?= $i+1 ?></summary><div class="nx-stack">
<?php foreach ($collection['fields'] as $field=>[$label,$max,$kind]): $fieldName=$section.'['.$i.']['.$field.']';$value=$g[$section][$i][$field]??''; ?>
<label><?= $e($label) ?><?php if ($kind==='image'): ?><?= $imageSelect($fieldName,$value) ?><?php elseif ($kind==='textarea'): ?><textarea name="<?= $e($fieldName) ?>" maxlength="<?= $max ?>" rows="3"><?= $e($value) ?></textarea><?php else: ?><input name="<?= $e($fieldName) ?>" maxlength="<?= $max ?>" value="<?= $e($value) ?>" <?= $kind==='url'?'placeholder="/page/proyecto o https://…"':'' ?>><?php endif ?></label>
<?php endforeach ?></div></details><?php endfor ?>
