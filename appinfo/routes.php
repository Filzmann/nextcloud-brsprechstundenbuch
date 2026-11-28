<?php
return ['routes'=>[
 ['name'=>'page#index','url'=>'/','verb'=>'GET'],
 ['name'=>'api#list','url'=>'/api/sprechstunden','verb'=>'GET'],
 ['name'=>'api#create','url'=>'/api/sprechstunden','verb'=>'POST'],
 ['name'=>'api#delete','url'=>'/api/sprechstunden/{id}','verb'=>'DELETE','requirements'=>['id'=>'\\d+']],
 ['name'=>'api#list_entries','url'=>'/api/sprechstunden/{id}/eintraege','verb'=>'GET','requirements'=>['id'=>'\\d+']],
 ['name'=>'api#create_entry','url'=>'/api/sprechstunden/{id}/eintraege','verb'=>'POST','requirements'=>['id'=>'\\d+']],
 ['name'=>'api#list_faelle','url'=>'/api/sprechstunden/{id}/faelle','verb'=>'GET','requirements'=>['id'=>'\\d+']],
 ['name'=>'api#create_fall','url'=>'/api/sprechstunden/{id}/faelle','verb'=>'POST','requirements'=>['id'=>'\\d+']],
 ['name'=>'api#list_all_faelle','url'=>'/api/faelle','verb'=>'GET'],
 ['name'=>'api#update_fall','url'=>'/api/faelle/{id}','verb'=>'PUT','requirements'=>['id'=>'\\d+']],
 ['name'=>'api#set_fall_status','url'=>'/api/faelle/{id}/status','verb'=>'POST','requirements'=>['id'=>'\\d+']],
 ['name'=>'admin#list_bereiche','url'=>'/api/admin/bereiche','verb'=>'GET'],
 ['name'=>'admin#set_bereiche','url'=>'/api/admin/bereiche','verb'=>'POST'],
]];
