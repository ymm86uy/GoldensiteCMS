<?php
use Modules\GoldensiteStickers\Controller as StickerController;
foreach (['GET','POST'] as $method) $router->add($method,'/admin/stickers',[StickerController::class,'index']);
$router->get('/admin/stickers/export/{id}',[StickerController::class,'export']);
$router->get('/api/stickers/catalog',[StickerController::class,'catalog']);
$router->get('/api/stickers/summary',[StickerController::class,'summary']);
$router->post('/api/stickers/react',[StickerController::class,'react']);
