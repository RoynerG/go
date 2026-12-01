<?php
/** @var ?array $local @var array $values @var array $options @var ?string $loadError */
$editing = $local !== null;
$action = $editing ? url('/panel/inmuebles/' . (int) $local['id'] . '/editar') : url('/panel/inmuebles/nuevo');
$v = static fn (string $key): string => e(is_array($values[$key] ?? null) ? '' : ($values[$key] ?? ''));
$select = static function (string $name, array $items, $current, string $placeholder, bool $required = true): string {
    $html = '<select name="' . e($name) . '" id="f-' . e($name) . '"' . ($required ? ' required' : '') . '><option value="">' . e($placeholder) . '</option>';
    foreach ($items as $item) {
        $value = (string) ($item['id'] ?? $item['value'] ?? '');
        $label = (string) ($item['name'] ?? $item['label'] ?? $item['nombre'] ?? $value);
        $html .= '<option value="' . e($value) . '"' . ((string) $current === $value ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html . '</select>';
};
$checks = static function (string $name, array $items, array $current): string {
    $current = array_map('strval', $current);
    $known = array_map(static fn ($i) => (string) $i['value'], $items);
    foreach (array_diff($current, $known) as $extra) {
        $items[] = ['value' => $extra, 'label' => $extra];
    }
    $html = '';
    foreach ($items as $item) {
        $value = (string) $item['value'];
        $html .= '<label class="check-chip"><input type="checkbox" name="' . e($name) . '[]" value="' . e($value) . '"'
            . (in_array($value, $current, true) ? ' checked' : '') . '><span>' . e($item['label']) . '</span></label>';
    }
    return $html ?: '<p class="muted">Sin opciones configuradas en WordPress.</p>';
};
$portada = $values['portada'] ?? null;
$galeria = $values['galeria'] ?? [];
$disabled = $loadError !== null && !$options;
?>
<a class="back-link" href="<?= e($editing ? url('/panel/inmuebles/' . (int) $local['id']) : url('/panel/inmuebles')) ?>">‹ <?= $editing ? 'Volver a la ficha' : 'Volver a inmuebles' ?></a>

<?php if ($loadError): ?>
  <div class="alert alert-error"><strong>No se pudo cargar desde WordPress.</strong> <?= e($loadError) ?></div>
<?php endif; ?>

<form class="property-form" method="post" action="<?= e($action) ?>" data-property-form enctype="multipart/form-data" novalidate
      data-media-url="<?= e(url('/panel/media')) ?>" data-contact-url="<?= e(url('/panel/contactos')) ?>">
  <?= csrf_field() ?>
  <fieldset <?= $disabled ? 'disabled' : '' ?>>

  <section class="card form-section">
    <header><h3>Informacion basica</h3><p>Lo que vera el cliente en la web y en los portales.</p></header>
    <div class="grid">
      <label class="field span-2"><span>Titulo <em>*</em></span>
        <input name="titulo" value="<?= $v('titulo') ?>" required minlength="10" maxlength="100" placeholder="Ej. Apartamento con vista al mar en Bocagrande" data-counter>
      </label>
      <label class="field span-2"><span>Texto corto <small>para buscadores (opcional)</small></span>
        <input name="texto_corto" value="<?= $v('texto_corto') ?>" maxlength="160" data-counter>
      </label>
      <label class="field span-full"><span>Descripcion <em>*</em></span>
        <textarea name="descripcion" rows="6" required minlength="30" data-counter><?= $v('descripcion') ?></textarea>
        <small class="help">No incluyas telefonos, correos ni enlaces: los portales los rechazan.</small>
      </label>
    </div>
  </section>

  <section class="card form-section">
    <header><h3>Clasificacion</h3></header>
    <div class="grid">
      <label class="field"><span>Tipo de inmueble <em>*</em></span><?= $select('tipo_inmueble', $options['tipos'] ?? [], $values['tipo_inmueble'] ?? '', 'Elige un tipo') ?></label>
      <label class="field"><span>Categoria <em>*</em></span><?= $select('categoria', $options['categorias'] ?? [], $values['categoria'] ?? '', 'Elige una categoria') ?></label>
      <label class="field"><span>Destinacion <em>*</em></span><?= $select('destinacion', $options['destinaciones'] ?? [], $values['destinacion'] ?? '', 'Elige una destinacion') ?></label>
      <label class="field"><span>Estrato <em>*</em></span><?= $select('estrato', $options['estratos'] ?? [], $values['estrato'] ?? '', 'Elige el estrato') ?></label>
    </div>
  </section>

  <section class="card form-section">
    <header><h3>Precios</h3><p>Escribe venta, arriendo o ambos. Sin puntos ni signos.</p></header>
    <div class="grid">
      <label class="field"><span>Precio de venta</span><input type="number" name="precio_venta" min="0" step="1" value="<?= $v('precio_venta') ?>" inputmode="numeric" data-money></label>
      <label class="field"><span>Precio de arriendo</span><input type="number" name="precio_arriendo" min="0" step="1" value="<?= $v('precio_arriendo') ?>" inputmode="numeric" data-money></label>
      <label class="field"><span>IVA del arriendo <small>solo comerciales</small></span><input type="number" name="precio_iva" min="0" step="1" value="<?= $v('precio_iva') ?>" inputmode="numeric" data-money></label>
      <label class="field"><span>Administracion</span><input type="number" name="precio_admin" min="0" step="1" value="<?= $v('precio_admin') ?>" inputmode="numeric" data-money></label>
    </div>
  </section>

  <section class="card form-section">
    <header><h3>Medidas y espacios</h3></header>
    <div class="grid grid-4">
      <label class="field"><span>Area construida (m²) <em>*</em></span><input type="number" name="area_construida" min="1" step="0.01" required value="<?= $v('area_construida') ?>"></label>
      <label class="field"><span>Area privada (m²)</span><input type="number" name="area_privada" min="0" step="0.01" value="<?= $v('area_privada') ?>"></label>
      <label class="field"><span>Area terreno (m²)</span><input type="number" name="area_terreno" min="0" step="0.01" value="<?= $v('area_terreno') ?>"></label>
      <label class="field"><span>Ano de construccion</span><input type="number" name="ano_construccion" min="1800" max="<?= (int) date('Y') + 3 ?>" value="<?= $v('ano_construccion') ?>"></label>
      <label class="field"><span>Habitaciones <em>*</em></span><input type="number" name="habitaciones" min="0" required value="<?= $v('habitaciones') ?>"></label>
      <label class="field"><span>Banos <em>*</em></span><input type="number" name="banos" min="0" required value="<?= $v('banos') ?>"></label>
      <label class="field"><span>Parqueaderos <em>*</em></span><input type="number" name="parqueaderos" min="0" required value="<?= $v('parqueaderos') ?>"></label>
      <label class="field"><span>Piso</span><input type="number" name="pisos" min="0" value="<?= $v('pisos') ?>"></label>
      <label class="field"><span>Depositos</span><input type="number" name="depositos" min="0" value="<?= $v('depositos') ?>"></label>
      <label class="field span-2"><span>Referencia catastral</span><input name="referencia_catastral" value="<?= $v('referencia_catastral') ?>"></label>
    </div>
  </section>

  <section class="card form-section">
    <header><h3>Ubicacion</h3><p>Las coordenadas se toman del barrio para los portales.</p></header>
    <div class="grid">
      <label class="field span-2"><span>Direccion <em>*</em></span><input name="direccion" required value="<?= $v('direccion') ?>" placeholder="Ej. Carrera 2 # 8-45"></label>
      <label class="field span-2"><span>Barrio <em>*</em></span><?= $select('barrio', $options['barrios'] ?? [], $values['barrio'] ?? '', 'Elige el barrio') ?></label>
    </div>
  </section>

  <section class="card form-section">
    <header><h3>Caracteristicas</h3><p>Marca todo lo que tiene el inmueble.</p></header>
    <h4 class="subhead">Internas</h4>
    <div class="check-grid"><?= $checks('internas', $options['internas'] ?? [], (array) ($values['internas'] ?? [])) ?></div>
    <h4 class="subhead">Externas</h4>
    <div class="check-grid"><?= $checks('externas', $options['externas'] ?? [], (array) ($values['externas'] ?? [])) ?></div>
  </section>

  <section class="card form-section">
    <header><h3>Propietario y consultor</h3></header>
    <div class="grid">
      <div class="field span-2">
        <label for="f-id_propietario">Propietario</label>
        <div class="input-with-action">
          <?= $select('id_propietario', $options['propietarios'] ?? [], $values['id_propietario'] ?? '', 'Elige un propietario', false) ?>
          <button class="btn btn-ghost" type="button" data-new-contact="propietarios" data-target="f-id_propietario">+ Nuevo</button>
        </div>
      </div>
      <label class="field"><span>¿Lo capto un consultor?</span>
        <select name="fue_captado" data-toggle-consultor>
          <option value="No"<?= ($values['fue_captado'] ?? 'No') !== 'Si' ? ' selected' : '' ?>>No</option>
          <option value="Si"<?= ($values['fue_captado'] ?? '') === 'Si' ? ' selected' : '' ?>>Si</option>
        </select>
      </label>
      <div class="field" data-consultor-field <?= ($values['fue_captado'] ?? '') === 'Si' ? '' : 'hidden' ?>>
        <label for="f-id_consultor">Consultor</label>
        <div class="input-with-action">
          <?= $select('id_consultor', $options['consultores'] ?? [], $values['id_consultor'] ?? '', 'Elige un consultor', false) ?>
          <button class="btn btn-ghost" type="button" data-new-contact="consultores" data-target="f-id_consultor">+ Nuevo</button>
        </div>
      </div>
    </div>
  </section>

  <section class="card form-section">
    <header><h3>Fotos</h3><p>JPG, PNG o WEBP de maximo 3 MB. La portada es la primera foto en todos los portales.</p></header>
    <div class="media-grid">
      <div class="media-slot" data-portada>
        <span class="media-label">Portada <em>*</em></span>
        <div class="media-tile<?= $portada ? ' has-image' : '' ?>" data-portada-tile>
          <?php if ($portada): ?><img src="<?= e($portada['url']) ?>" alt="Portada actual"><?php endif; ?>
          <label class="media-pick"><input type="file" accept="image/jpeg,image/png,image/webp" data-upload="portada"><span><?= $portada ? 'Cambiar' : 'Elegir portada' ?></span></label>
        </div>
        <input type="hidden" name="portada_id" value="<?= e($portada['id'] ?? '') ?>">
      </div>
      <div class="media-slot media-slot-wide">
        <span class="media-label">Galeria <small data-gallery-count><?= count($galeria) ?>/20</small></span>
        <div class="gallery-edit" data-gallery>
          <?php foreach ($galeria as $img): ?>
            <figure class="media-tile has-image" data-gallery-item draggable="true">
              <img src="<?= e($img['url']) ?>" alt="">
              <input type="hidden" name="galeria_ids[]" value="<?= (int) $img['id'] ?>">
              <button type="button" class="tile-remove" data-remove-image aria-label="Quitar foto">×</button>
            </figure>
          <?php endforeach; ?>
          <label class="media-tile media-add"><input type="file" accept="image/jpeg,image/png,image/webp" multiple data-upload="galeria"><span>+ Agregar fotos</span></label>
        </div>
        <small class="help">Arrastra las fotos para cambiar el orden.</small>
      </div>
    </div>
  </section>
  </fieldset>

  <div class="form-footer">
    <p class="muted" data-form-status><?= $editing ? 'Los cambios se guardan en WordPress y luego se envian a los portales.' : 'El inmueble se crea en WordPress como Disponible.' ?></p>
    <a class="btn btn-ghost" href="<?= e($editing ? url('/panel/inmuebles/' . (int) $local['id']) : url('/panel/inmuebles')) ?>">Cancelar</a>
    <button class="btn btn-primary" type="submit" <?= $disabled ? 'disabled' : '' ?>><?= $editing ? 'Guardar cambios' : 'Crear inmueble' ?></button>
  </div>
</form>

<dialog class="dialog" id="contact-dialog">
  <form method="post" data-contact-form>
    <h3 data-contact-title>Nuevo contacto</h3>
    <label class="field"><span>Nombre <em>*</em></span><input name="nombre" required maxlength="120"></label>
    <label class="field"><span>Celular</span><input name="celular" inputmode="tel" maxlength="30"></label>
    <label class="field"><span>Correo</span><input name="correo" type="email" maxlength="180"></label>
    <div class="dialog-actions">
      <button class="btn btn-ghost" type="button" data-close-dialog>Cancelar</button>
      <button class="btn btn-primary" type="submit">Guardar</button>
    </div>
  </form>
</dialog>
