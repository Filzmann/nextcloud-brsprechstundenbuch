<?php
return ['routes'=>[
 ['name'=>'page#index','url'=>'/','verb'=>'GET'],
 ['name'=>'api#list','url'=>'/api/sprechstunden','verb'=>'GET'],
 ['name'=>'api#create','url'=>'/api/sprechstunden','verb'=>'POST'],
 ['name'=>'api#list_entries','url'=>'/api/sprechstunden/{id}/eintraege','verb'=>'GET','requirements'=>['id'=>'\\\\d+']],
 ['name'=>'api#create_entry','url'=>'/api/sprechstunden/{id}/eintraege','verb'=>'POST','requirements'=>['id'=>'\\\\d+']],
]];
