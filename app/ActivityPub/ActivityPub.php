<?php

namespace App\ActivityPub;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Team;
use App\Models\Campaign;
use App\Models\Post;
use App\Models\Apfollower;
use App\Models\Apfollowing;
use App\Models\Timeline;
use App\Models\Like;
use App\Models\Announce;
use App\Models\Block;
use App\Models\Member;
use App\Models\Reply;


use Illuminate\Routing\Router;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Auth;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

use App\ActivityPub\HTTPSignature;
use App\ActivityPub\ActivityPub;
use App\Jobs\EnviarActividadToActor;

use HTMLPurifier;
use HTMLPurifier_Config;
use DateTime;

class ActivityPub 
{

    public $user=null;

    public function __construct($user=null)
    {
        $this->user = $user;
    }

    static function GetIdentidad($user=null)
    {
        if (is_null($user)) $user=Auth::user();
        if (!$user) return false;
        if ($user->current_team_id)
        {
            $team=Team::find($user->current_team_id);
            return $team;
        }
        return $user;
    }

    static function GetIdentidadBySlug($slug)
    {
        $user=User::where('slug',$slug)->first();
        if (!$user) $user=Team::where('slug',$slug)->first();
        if (!$user) $user=Campaign::where('slug',$slug)->first();
        return $user;
    }

    public function GetActorByUrl($url)
    {
        if(!\p3k\url\is_url($url)) return false;
        // Si el actor se borra 
        $key="actor_".$url;
        if ($out=Cache::get($key)) 
          return $out;
        $out=$this->GetObjectByUrl($url,60);
        if (is_null($out)) return ['error'=>'response null'];
        if (isset($out['error'])) return $out;
        if (isset($out['following'])) $out['countfollowing']=$this->GetColeccion($out['following'],true);
        if (isset($out['followers'])) $out['countfollowers']=$this->GetColeccion($out['followers'],true);
        $d=explode("/",$url)[2];
        if (isset($out['preferredUsername']))
        {
            $out['userfediverso']=$out['preferredUsername']."@$d";
            if (!isset($out['name'])) $out['name']=$out['preferredUsername'];
        }
        else
        {
            if (isset($out['type']))
            {
                if ($out['type']=="Tombstone")
                {
                  $out['error']="Actor borrado";
                  return $out;
                }
            }
            Log::error('234698'.print_r($out,1));
            $out['error']='Actor Inválido';
            return $out;
        }
        Cache::put($key,$out,3600*24);
        return $out;
    }

    public function GetObjectByUrl($url,$cache=false)
    {
        // hay que revisar esta política de cache, guardar en caché pública solo objetos públicos, distinto ttl según type del objeto
        if (is_array($url)) return $url;
        if(!\p3k\url\is_url($url)) return false;
        if ($out=Cache::get($url)) return $out;
        $domain=parse_url($url, PHP_URL_HOST);
        if (false)
        if (parse_url($url, PHP_URL_HOST) == parse_url(env('APP_URL'), PHP_URL_HOST))
        {
            $request = Request::get($url, 'GET');
            $response = app()->handle($request);
            $status = $response->getStatusCode();
            $body = $response->getContent();
            $out=json_decode($body,true);
            if ($out) return $out;
        }
        $idbantmp="idbantmp $domain";
        if ($out=Cache::get($idbantmp))
        {
          return $out;
        }
        $idca="$domain ".date("Y-m-d H").( (int)(date('i')/5)); // 5 minutos
        $num=(int)Cache::get($idca);
        if ($num++>100) Log::info("muchas peticiones a $domain ($num) ".date("YmdHis"));
        if ($num++>100) return ['error'=>"muchas peticiones a $domain ($num) ".date("YmdHis"),'codhttp'=>8080]; //    150 parecen muchas, con 100 va piano
        Cache::put($idca,$num,3600);
        $out=$this->GetUrlFirmado($url);
        if ($cache===false) $cache=60*24*15;
        if (!(is_array($out)))
        {
            $out=['error'=>"No es array: $url - $out"];
            Log::info($out);
            $cache=120;
        }
        if (isset($out['codhttp']))
        {
            $num=(int)("$out[codhttp]"[0]);
            if ($num > 2)
            {
                if ($cache > (60*60)) $cache=3600;  // para peticiones con errores http las dejamos en cache solo una hora como mucho
                switch($out['codhttp'])
                {
                    case(429):
                        $out=['error'=>'temporal too may','codhttp'=>$out['codhttp']];
                        $cache=60;
                        break;
                    case(410): // Gone
                        $cache=60*24*365;
                        break;
                    case(401): // Request not signed
                    case(403): //Forbidden
                        $cache=0; // Las peticiones fallidas no se pueden guardar en cache pues es posible que sea que el usuario que firma no tiene autorizacion
                        break;
                    case(404): 
                        $cache=60*24*365;
                        break;
                    case(8010):  // este código es inventado por mi, es cuando no recibimos un json (normalmente  es una respueata html)
                        $cache=60;
                        break;
                    default:
                        Log::info("check codigos ".print_r($out,1)); // Hay que procesar todos los códigos de error http
                }
            }            
        }
        if (isset($out['errorcurl']))
        {
            if ($out['errorcurl']>0)
            {
                $out=['error'=>'curl','coderror'=>$out['errorcurl']];
                Log::info($out);
                // Estos son errores de conexión, pueden ser tanto error puntual de conexión
                // habría que controlar los reintentos en base al host y no a la url
                // (aunque también pueden ser errores 5xx que sea solo con una url y no con
                // el host
                $cache=0;
            }
        }
        if (isset($out['type']))
        {
            if ($out['type']=='Tombstone')
                $cache=60*24*365;
        }
        if (isset($out['error']))
            $cache=30;
        if ($cache===false) $cache=60*24*15;
        #Log::info("guardo cache ($cache) $url");
        if ($cache > 0) Cache::put($url,$out,$cache*60);
        return $out;
    }

    public function GetActorByUsername($username)
    {
        $username=trim($username);
        if (strlen($username<3)) return false;
        if ($username[0]=='@')
            $username=substr($username,1);
        $dica="actor by username $username";
        $actor=Cache::get($dica);
        if ($actor) return $actor;
        $parts=explode("@",$username);
        if (count($parts)==2)
        {
            $dica="actor 2 by username $username";
            $name=$parts[0];
            $domain=strtolower($parts[1]);
            // compobamos si $domain es un dominio válido con regexp (letras, numeros, guiones y punto)
            if (preg_match('/^[a-z0-9.-]+$/',$domain))
            {
                $url='https://'.$domain.'/.well-known/webfinger?resource=acct:'.$name.'@'.$domain;
                $idcache=$url;
                $actor=Cache::get($idcache);
                if (!$actor)
                    $actor=$this->GetUrlFirmado($url);
                if ($actor)
                {
                    Cache::put($idcache,$actor,3600*24*30);
                    $url=false;
                    if (isset($actor['links']))
                    foreach ($actor['links'] as $link)
                    {
                        if ($url===false) // Si no hemos encontrado el self
                            if (isset($link['rel']) && $link['rel']=='self')
                                $url=$link['href'];
                        if ($link['rel']=='self')
                            if (isset($link['rel']) && $link['rel']=='self')
                                $url=$link['href'];
                    }
                    if ($url)
                    {
                        $actor=$this->GetActorByUrl($url);
                        if (!is_array($actor) || isset($actor['error']) || empty($actor['id']))
                            return false;
                        Cache::put($dica,$actor,3600*24*15);
                        return $actor;
                    }
                }
            }
            return false;
        }
    }

    public function seguir($actor)
    {
        if ($actor['id']==$this->user->GetActivity()['id'])
            return false;
        $Follow = new Apfollowing();
        $Follow->object = $actor['id'];
        $Follow->actor = $this->user->GetActivity()['id'];
        $Follow->save();
        $id=$Follow->id;
        $activity=[
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => route('activitypub.actor', ['slug' => $this->user->slug]).'/'.$id,
            'type' => 'Follow',
            'actor' => route('activitypub.actor', ['slug' => $this->user->slug]),
            'object' => $actor['id']
        ];
        $activity=json_encode($activity);
        $response=$this->EnviarActividadPOST($activity,$actor['inbox']);
        if (((string)$response)[0]!='2')
        {            
            $Follow->delete();
            return false;
        }
        return true;
    }
    
    public function dejarDeSeguir($actor)
    {
        $Follow = Apfollowing::where('object', $actor['id'])->where('actor', $this->user->GetActivity()['id'])->first();
        if ($Follow)
        {
            $id=$Follow->id;
            Apfollowing::where('object', $actor['id'])->where('actor', $this->user->GetActivity()['id'])->delete();
            $activity=[
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => route('activitypub.actor', ['slug' => $this->user->slug]).'/'.$id,
                'type' => 'Undo',
                'actor' => route('activitypub.actor', ['slug' => $this->user->slug]),
                'object' => [
                    'type' => 'Follow',
                    'actor' => route('activitypub.actor', ['slug' => $this->user->slug]),
                    'object' => $actor['id']
                ]
            ];
            $activity=json_encode($activity);
            $response=$this->EnviarActividadPOST($activity,$actor['inbox']);
            if (((string)$response)[0]!='2')
            {
                Log::info("ERROR hay que controlar aqui codigo respuesta $response y mandarlo a un job");
                return false;
            }
            return true;
        }
        return false;
    }

    public function siguiendo($actor)
    {
        $id=$actor['id'];
        $Follow = Apfollowing::where('object', $id)->where('actor', $this->user->GetActivity()['id'])->first();
        if ($Follow)
            return true;
        return false;
    }

    public function tesigue($actor)
    {
        $id=$actor['id'];
        $Follow = Apfollower::where('object', $id)->where('actor', $this->user->GetActivity()['id'])->first();
        if ($Follow)
            return true;
        return false;
    }

    public function GetOutbox($actor,$limite=50)
    {

        if (!(isset($actor['outbox'])))
            return false;
        $outbox=$actor['outbox'];
        $outbox=$this->GetUrlFirmado($outbox);
        if (isset($outbox['orderedItems']))
            return $outbox['orderedItems'];
        $list=[];
        if (isset($outbox['first']))
        {
            $outbox=$this->GetUrlFirmado($outbox['first']);
            if (!(isset($outbox['orderedItems']))) Log::info('489974857349'.print_r($outbox,1));
            $list=$outbox['orderedItems'];
            while (isset($outbox['next']))
            {
                #$outbox=$this->GetUrlFirmado($this->user,$outbox['next']);
                $list=array_merge($list,$outbox['orderedItems']);
                if (count($list)>$limite)
                    return array_slice($list,0,$limite);
            }
            return $list;
        }
        return $list;
    }

    public function GetCountCollection($idlist)
    {
        $idcache="gc  ".md5(json_encode($idlist));
        $num=Cache::get($idcache);
        if ($num) return $num;
        $obj=$this->GetObjectByUrl($idlist,5); // 5 minutos de ttl
        #Log::info(print_r($obj,1));
        if (array_is_list($obj))
        {
            Cache::put($idcache,count($obj),60*5);
            return count($obj);
        }
        if (isset($obj['totalItems']))
        {
            Cache::put($idcache,$obj['totalItems'],60*5);
            return $obj['totalItems'];
        }
        if (isset($obj['first']))
        {
            if (is_array($obj['first']))
                if (isset($obj['first']['items']))
                    return count($obj['first']['items']);
            
        } 
        return false;
    }

    public function GetListCollection($idlist,$limite=0)
    {
        // funcion depreciada a favor de GetColeccion
        // esta función estaría guay que guardara en cache persistente y comprobara solo si hay nuevos
        $idcache="list collection  ".$idlist;
        $out=Cache::get($idcache);
        if ($out) Log::debug(print_r($out,1));
        if ($out) return $out;
        $cachetmp="persistente $idlist";
        $cachetmp=Cache::get($cachetmp);
        if (!(is_array($cachetmp))) 
            $list=[];
        else
            $list=$cachetmp;
        $col=$this->GetObjectByUrl($idlist,5);
        // Hemos encontrado un error donde $col no tenía type
        if (!(is_array($col))) Log::info('5875487'.print_r($col,1));
        if (!(isset($col['type']))) Log::info('5874ruirj'.print_r($col,1));
        // esto tiene tipo collection y un first
        if ($col['type']!='Collection')
        {
            Log::error(print_r($col,1));
            return [];
        }

        if (isset($col['first']))
        {
            $seguir=true;
            $col=$this->GetObjectByUrl($col['first'],5);
            while ( (count($col['items'])>0)  &&  ($seguir))
            {
                if ($col['type']!='CollectionPage')
                {
                    Log::info("Revisar cuando ocurra este error, debe ser limite de peticiones, errores de conexión...");
                    Log::info(print_r($col,1));
                    return $list;
                }
                foreach ($col['items'] as $item)
                {
                    if (is_array($item)) $item=$item['id'];
                    /*
                        Esto está mal, puede que ya tengamos un elemento pero haya falta seguir, porque ese elemento lo 
                        hemos recibido en algún inbox de nuestros usuarios.
                        Tal vez en el listado persistente habría que apuntar cuales vienen de esta función, o cuando
                        recibamos un reply a nuestro inbox apuntarlo como "flotante" o algo así, de manera que aquí 
                        lo ignoremos a la hora de comprobar si hemos llegado al final
                    */
                    if (in_array($item,$list))
                        $seguir=false; // en cuanto me encuentro un elemento que ya teníamos significa que estamos sincronizados
                    else
                        $list=array_merge([$item],$list);
                }
                if (!(isset($col['next']))) $seguir=false;
                if ($seguir)
                {
                    $col=$this->GetObjectByUrl($col['next'],5);
                }
            }
        }
        Cache::put($cachetmp,$list,60*60*24*30*3);
        Cache::put($idcache,$list,5);
        return $list;
    }

    public function GetColeccion($idlist,$solocount=false,$limite=false)
    {
        #Log::info(print_r($idlist,1));
        if (is_string($idlist))
            $col=$this->GetObjectByUrl($idlist,1);
        else
            $col=$idlist;
        if (!is_array($col))
        {
          Log::error("No entiendo porque entramos aquí, idlist es $idlist");
        }
        if (array_is_list($col))
        {
            if ($solocount) return count($col);
            return $col;
        }
        if ($solocount) if (isset($col['totalItems'])) return $col['totalItems'];
        if ((isset($col['error'])) && ($solocount)) return "?";
        if (isset($col['error'])) return $col;
        if  ((isset($col['type'])) &&  ( ($col['type']=='Collection') ||   ($col['type']=='OrderedCollection') )  ) 
        {
            $items=[];
            if (isset($col['orderedItems']))
            {
                $items=$col['orderedItems'];
            }
            if (isset($col['first'])) // puede ser que nos de el nº pero no estén visibles los elementos
            {
                $x=$col['first'];
                $col=$this->GetObjectByUrl($col['first'],1);
                if (isset($col['error']))
                {
                    if ($solocount) return "?";
                    return $col;
                }
                if (isset($col['items']))
                    $items=$col['items'];
                if (isset($col['orderedItems']))
                    $items=$col['orderedItems'];
                if (count($items)>=$limite) return $items;
            }

                while (isset($col['next']))
                {
                    $col=$this->GetObjectByUrl($col['next'],1);
                    if (isset($col['error']))
                    {
                        if ($solocount) return "?";
                        return $col;
                    }
                    if (isset($col['items']))
                        foreach ($col['items'] as $i)
                        {
                            if (is_string($i))
                                $items[]=$i;
                            else
                                $items[]=$i['id'];
                        }
                    if (isset($col['orderedItems']))
                        foreach ($col['orderedItems'] as $i)
                        {
                            if (is_string($i))
                                $items[]=$i;
                            else
                            {
                                $items[]=$i['id'];
                                Cache::Put($i['id'],$i,60*60*24);
                            }
                            if (count($items)>=$limite) return $items;
                        }
                    if ($solocount)
                    if (count($items)>10000) 
                      return " > 10k ";
                    
                }
                if ($solocount) return count($items);
                return $items;
            
            return false;
        }
        else
        {

            Log::info("log 237329873 $idlist");
            Log::info(print_R($col,1));
            Log::error('3459749543');
            return false;
        }
    }

    /**
     * Devuelve la lista de miembros (activos y pendientes) de una campaña
     * remota junto con su rol, a partir de la colección members extendida
     * con 'statuses' y 'pendingItems'.
     */
    public function GetModeratorsForAdmin($moderatorsUrl)
    {
        $result = [];
        $col = $this->GetObjectByUrl($moderatorsUrl, 1);
        if (!is_array($col) || isset($col['error'])) return $result;

        $pages = [];
        if (isset($col['first'])) {
            $page = $this->GetObjectByUrl($col['first'], 1);
            $guard = 0;
            while (is_array($page) && !isset($page['error']) && $guard++ < 20) {
                $pages[] = $page;
                $next = $page['next'] ?? null;
                if (!$next) break;
                $page = $this->GetObjectByUrl($next, 1);
            }
        } else {
            $pages[] = $col;
        }

        $items = [];
        $pending = [];
        $statuses = [];
        foreach ($pages as $page) {
            foreach (($page['statuses'] ?? []) as $k => $v) {
                $statuses[$k] = $v;
            }
            foreach (($page['orderedItems'] ?? []) as $item) {
                $id = is_array($item) ? ($item['id'] ?? null) : $item;
                if ($id) $items[$id] = true;
            }
            foreach (($page['items'] ?? []) as $item) {
                $id = is_array($item) ? ($item['id'] ?? null) : $item;
                if ($id) $items[$id] = true;
            }
            foreach (($page['pendingItems'] ?? []) as $item) {
                $id = is_array($item) ? ($item['id'] ?? null) : $item;
                if ($id) $pending[$id] = true;
            }
        }

        foreach (array_keys($items) as $id) {
            $result[] = [
                'object' => $id,
                'status' => $statuses[$id] ?? 'editor',
                'pending' => false,
            ];
        }
        foreach (array_keys($pending) as $id) {
            if (isset($items[$id])) continue;
            $result[] = [
                'object' => $id,
                'status' => $statuses[$id] ?? 'Invite',
                'pending' => true,
            ];
        }
        return $result;
    }


    public function InBox($activity)
    {
        // Aquí llega la petición con la firma verificada
        #Log::info(print_r($activity,1));
        #if (isset($activity["object"]["attributedTo"]))
            /*
            if ( $activity["object"]["attributedTo"] != $activity['actor'] )
            {
                Log::error("111 distinto actor y attributedTo ".$activity["object"]["attributedTo"] . ' ' . $activity['actor'].print_r($activity,1) );
                
                return response()->json(['error'=>'actor not equal attributedTo'],400);
            }
    
            if (isset($activity['object']))
            {
                if (is_array($activity['object']))
                    $o=$activity['object']['id'];
                else
                    $o=$activity['object'];
            }
            else
              $o="";
            
            */
        Log::info("InBox ".$this->user->slug.": type: $activity[type] | actor: $activity[actor]".print_R($activity,1));
        $moderationActor = $activity['actor'] ?? null;
        if ($moderationActor && \App\Models\ModerationRule::blocksActor($moderationActor)) {
            Log::info('[MODERATION] Actividad bloqueada por regla de moderación: '.$moderationActor);
            return response()->json(['message' => 'Blocked'],202);
        }
        switch($activity['type']) {
            case 'Follow':
                $url=$activity['actor'];
                $actor = $this->GetActorByUrl($url);
                Apfollower::where('object', $activity['actor'])->where('actor', $this->user->GetActivity()['id'])->delete();
                $apFollow = new Apfollower();
                $apFollow->object = $activity['actor'];
                $apFollow->actor = $this->user->GetActivity()['id'];
                $apFollow->save();
                $activity=[
                    '@context' => 'https://www.w3.org/ns/activitystreams',
                    // esta ruta no existe pero es única
                    'id' => route('activitypub.actor', ['slug' => $this->user->slug]).'/'.$apFollow->id,
                    'type' => 'Accept',
                    'actor' => route('activitypub.actor', ['slug' => $this->user->slug]),
                    'object' => $activity
                ];
                Queue::push(new EnviarActividadToActor($this->user,$actor['id'],$activity));
                return response()->json(['message' => 'Follow request received'],202);
            case 'Undo':
            {
                $undoObject = $activity['object'] ?? null;
                $undoType = is_array($undoObject) ? ($undoObject['type'] ?? null) : null;
                switch ($undoType) {
                    case 'Follow':
                        Apfollower::where('object', $activity['actor'])->where('actor', $this->user->GetActivity()['id'])->delete();
                        return response()->json(['message' => 'Follow request received'],202);
                    case 'Announce':
                        Timeline::where('actor_id', $activity['actor'])->where('activity',$undoObject['id'])->delete();
                        Announce::where('actor',$activity['actor'])->where('object',$undoObject['object'])->delete();
                        return response()->json(['message' => 'Undo request received'],202);
                    case 'Like':
                        Like::where('actor',$activity['actor'])->where('object',$undoObject['object'])->delete();
                        return response()->json(['message' => 'Undo request received'],202);
                    case 'Block':
                        Log::info('undo block '.$activity['actor'].' '.$undoObject['object']);
                        Block::where('actor',$activity['actor'])->where('object',$undoObject['object'])->delete();
                        return response()->json(['message' => 'Undo request received'],202);
                    case 'Invite':
                        $invActor = MembershipFedi::idOf($undoObject['actor'] ?? null);
                        $invObject = MembershipFedi::idOf($undoObject['object'] ?? null);
                        $me = $this->user->GetActivity()['id'];
                        if (!$invActor || !$invObject || $invActor !== $activity['actor'] || $invObject !== $me) {
                            Log::warning('[INBOX-UNDO-INVITE] No autorizado');
                            return response()->json(['error' => 'Unauthorized'],403);
                        }
                        $deleted = Member::where('actor', $invActor)->where('object', $me)->where('status', 'Invite')->delete();
                        MembershipFedi::forgetModeratorsCache($invActor);
                        Log::info("[INBOX-UNDO-INVITE] Invitación retirada por $invActor para $me (filas: $deleted)");
                        return response()->json(['message' => 'Undo Invite'],202);
                    case 'Join':
                        $joinActor = MembershipFedi::idOf($undoObject['actor'] ?? null);
                        $joinObject = MembershipFedi::idOf($undoObject['object'] ?? null);
                        $me = $this->user->GetActivity()['id'];
                        if (!$joinActor || !$joinObject || $joinActor !== $activity['actor'] || $joinObject !== $me) {
                            Log::warning('[INBOX-UNDO-JOIN] No autorizado');
                            return response()->json(['error' => 'Unauthorized'],403);
                        }
                        $deleted = Member::where('actor', $me)->where('object', $joinActor)->where('status', 'Join')->delete();
                        MembershipFedi::forgetModeratorsCache($me);
                        Log::info("[INBOX-UNDO-JOIN] Join retirado por $joinActor en $me (filas: $deleted)");
                        return response()->json(['message' => 'Undo Join'],202);
                    default:
                        Log::info(print_r($activity,1));
                        Log::info('Unknown activity type (undo): ' . $activity['type'] . '/' . ($undoType ?? 'null'));
                        return response()->json(['message' => 'Unknow activity '.$activity['type']],202);
                }
            }
            case 'Accept':
            {
                $acceptObject = $activity['object'] ?? null;
                $acceptType = is_array($acceptObject) ? ($acceptObject['type'] ?? null) : null;
                $me = $this->user->GetActivity()['id'];
                switch ($acceptType) {
                    case 'Follow':
                        Apfollowing::where('object', $activity['actor'])->where('actor', $me)->update(['accept' => true]);
                        return response()->json(['message' => 'Accept'],202);
                    case 'Invite':
                        $invActor = MembershipFedi::idOf($acceptObject['actor'] ?? null);
                        $invObject = MembershipFedi::idOf($acceptObject['object'] ?? null);
                        if (!$invActor || !$invObject || $invActor !== $me || $invObject !== $activity['actor'] || $invActor === $invObject) {
                            Log::warning('[INBOX-ACCEPT-INVITE] No autorizado: ' . json_encode($activity));
                            return response()->json(['error' => 'Unauthorized'],403);
                        }
                        $updated = Member::where('actor', $invActor)->where('object', $invObject)->where('status', 'Invite')->update(['status' => 'editor']);
                        MembershipFedi::forgetModeratorsCache($invActor);
                        Log::info("[INBOX-ACCEPT-INVITE] Invitación aceptada: $invObject en $invActor (filas: $updated)");
                        return response()->json(['message' => 'Accept'],202);
                    case 'Join':
                        $joinActor = MembershipFedi::idOf($acceptObject['actor'] ?? null);
                        $joinObject = MembershipFedi::idOf($acceptObject['object'] ?? null);
                        if (!$joinActor || !$joinObject || $joinActor !== $me || $joinObject !== $activity['actor'] || $joinActor === $joinObject) {
                            Log::warning('[INBOX-ACCEPT-JOIN] No autorizado: ' . json_encode($activity));
                            return response()->json(['error' => 'Unauthorized'],403);
                        }
                        $updated = Member::where('actor', $joinObject)->where('object', $joinActor)->where('status', 'Join')->update(['status' => 'editor']);
                        MembershipFedi::forgetModeratorsCache($joinObject);
                        Log::info("[INBOX-ACCEPT-JOIN] Join aceptado: $joinActor en $joinObject (filas: $updated)");
                        return response()->json(['message' => 'Accept'],202);
                    default:
                        Log::info(print_r($activity,1));
                        Log::info('Unknown activity type: (accept)' . $activity['type'] . '/' . ($acceptType ?? 'null'));
                        return response()->json(['message' => 'Unknow activity '.$activity['type'] . '/' . ($acceptType ?? 'null')],202);
                }
            }
            case 'Reject':
            {
                $rejectObject = $activity['object'] ?? null;
                $rejectType = is_array($rejectObject) ? ($rejectObject['type'] ?? null) : null;
                $me = $this->user->GetActivity()['id'];
                switch ($rejectType) {
                    case 'Follow':
                        Apfollowing::where('actor', $activity['actor'])->where('object', $me)->delete();
                        return response()->json(['message' => 'Accept'],202);
                    case 'Invite':
                        $invActor = MembershipFedi::idOf($rejectObject['actor'] ?? null);
                        $invObject = MembershipFedi::idOf($rejectObject['object'] ?? null);
                        if (!$invActor || !$invObject || $invActor !== $me || $invObject !== $activity['actor']) {
                            Log::warning('[INBOX-REJECT-INVITE] No autorizado');
                            return response()->json(['error' => 'Unauthorized'],403);
                        }
                        $deleted = Member::where('actor', $invActor)->where('object', $invObject)->where('status', 'Invite')->delete();
                        MembershipFedi::forgetModeratorsCache($invActor);
                        Log::info("[INBOX-REJECT-INVITE] Invitación rechazada: $invObject en $invActor (filas: $deleted)");
                        return response()->json(['message' => 'Accept'],202);
                    case 'Join':
                        $joinActor = MembershipFedi::idOf($rejectObject['actor'] ?? null);
                        $joinObject = MembershipFedi::idOf($rejectObject['object'] ?? null);
                        if (!$joinActor || !$joinObject || $joinActor !== $me || $joinObject !== $activity['actor']) {
                            Log::warning('[INBOX-REJECT-JOIN] No autorizado');
                            return response()->json(['error' => 'Unauthorized'],403);
                        }
                        $deleted = Member::where('actor', $joinObject)->where('object', $joinActor)->where('status', 'Join')->delete();
                        MembershipFedi::forgetModeratorsCache($joinObject);
                        Log::info("[INBOX-REJECT-JOIN] Join rechazado: $joinActor en $joinObject (filas: $deleted)");
                        return response()->json(['message' => 'Accept'],202);
                    default:
                        Log::info(print_r($activity,1));
                        Log::info('Unknown activity type: (reject)' . $activity['type'] . '/' . ($rejectType ?? 'null'));
                        return response()->json(['message' => 'Unknow activity '.$activity['type'] . '/' . ($rejectType ?? 'null')],202);
                }
            }
            case 'Create':
            {
                // Comprobamos que el actor es el mismo que attributedTo
                if (is_string($activity['object']['attributedTo']))
                    $at=$activity['object']['attributedTo'];
                else
                    $at=$activity['object']['attributedTo']['id'];
                if ($at!=$activity['actor'])
                {
                    Log::error("Actor $activity[actor] es distinto a  attributedTo $at");
                    return response()->json(['error' => 'actor y attributedTo distintos'],401);
                }

                Cache::put($activity["object"]['id'],$activity["object"],3600*24*30);                                    
                
                if (isset($activity['object']['inReplyTo']))
                {
                   $object=$activity['object']['inReplyTo'];
                   $reply=$activity['object'];
                   if (is_array($object)) $object=$object['id'];
                   if (is_array($reply)) $reply=$reply['id'];
                   Reply::firstOrCreate([
                       'object'=>$object,
                       'reply'=>$reply
                   ]);
                }
                
                // Compruebo si el actor está entre los seguidos del usuario
                $seguido=Apfollowing::where('object', $activity['actor'])->where('actor', $this->user->GetActivity()['id'])->first();
                if ($seguido)
                {
                    $line= new Timeline();
                    $line->user=$this->user->GetActivity()['id'];
                    $line->actor_id=$activity['actor'];
                    $line->activity=$activity["object"]['id'];
                    $line->save();
                    return response()->json(['message' => 'Accept'],202);
                }
            }
            case 'Announce':
            {
                if (is_array($activity['object']))
                    $id=$activity['object']['id'];
                else
                    $id=$activity['object'];    
                if ($this->IsLocal($id))
                {
                    Announce::firstOrCreate(['actor'=>$activity['actor'],'object'=>$activity['object']]);
                }
                $seguido=Apfollowing::where('object', $activity['actor'])->where('actor', $this->user->GetActivity()['id'])->first();
                if ($seguido)
                {
                    // Evitamos los Like Dislike y otras actividades de lemmy porque no se deben ver en el timeline
                    $soportado=['Note','Page','Article','Event','Question'];
                    if (isset($activity['object']['type']))
                        if (!in_array($activity["object"]["type"],$soportado))
                            return response()->json(['message' => 'Accept'],202);
                    $line= new Timeline();
                    $line->user=$this->user->GetActivity()['id'];
                    $line->activity=$activity['id'];
                    $line->actor_id=$activity['actor'];
                    Cache::put($activity['id'],$activity,3600*30);
                    $line->save();
                }
                return response()->json(['message' => 'Accept'],202);
            }
            case 'Like':
            {
                Like::firstOrCreate(['actor'=>$activity['actor'],'object'=>$activity['object']]);
                Log::info('Petición de Like ok');
                return response()->json(['message' => 'OK'],200);
            }
            case 'Block':
            {
                Log::info('Recibo Block');
                Block::firstOrCreate(['actor'=>$activity['actor'],'object'=>$activity['object']]);
                return response()->json(['message' => 'OK'],200);
            }
            case 'Delete':
            {
                // se puede borra un objeto o un actor, y el actor implica más operaciones que simplemente marcarlo como Tombstone
                Cache::put($activity['object'],['type'=>'Tombstone'],3600*24*365);
                if ($activity['actor']==$activity['object'])
                {
                    TimeLine::where('actor_id',$activity['actor'])->delete();
                    // hay que eliminar followers y followings, blocks, members, Announces, likes, 
                    return response()->json(['message' => 'Accepted'],202);
                }
                // Para borrar no necesito el contenido del objeto, solo el id
                if (is_array($activity['object'])) $activity['object']=$activity['object']['id'];
                Timeline::where('activity', $activity['object'])->where('actor_id',$activity['actor'])->delete();
                Reply::where('object',$activity['object'])->orWhere('reply',$activity['object'])->delete();
                // hay que borrar nuestros likes, members y announces a este objeto
                
                // Si el objeto es un actor, (mismo id de object que actor que envía la actividad)
                // hay que eliminar también follors, members, y likes y announces recibidos                

                return response()->json(['message' => 'Accepted'],202);
                #Log::info('Petición de Delete '.print_r($activity,1));
            }
            case 'Update':
                if (is_array($activity['object'] ?? null)
                    && (($activity['object']['type'] ?? null) === 'CampaignMember')) {
                    $updObj = $activity['object'];
                    $updCampaign = MembershipFedi::idOf($updObj['campaign'] ?? null);
                    $updMember = MembershipFedi::idOf($updObj['member'] ?? null);
                    $updRole = $updObj['role'] ?? null;
                    $sender = MembershipFedi::idOf($activity['actor'] ?? null);
                    $me = $this->user->GetActivity()['id'];
                    if (!$updCampaign || !$updMember || !$sender || !in_array($updRole, ['admin', 'editor'], true)) {
                        Log::warning('[INBOX-MEMBER-UPDATE] Actividad inválida: ' . json_encode($activity));
                        return response()->json(['error' => 'Invalid Update'],400);
                    }
                    if ($updCampaign === $sender) {
                        // Actualización de rol emitida por la propia campaña hacia el member local.
                        if ($updMember !== $me) {
                            Log::warning('[INBOX-MEMBER-UPDATE] No dirigido a este inbox: ' . json_encode($activity));
                            return response()->json(['error' => 'Unauthorized'],403);
                        }
                        $updated = Member::where('actor', $updCampaign)
                            ->where('object', $updMember)
                            ->update(['status' => $updRole]);
                        MembershipFedi::forgetModeratorsCache($updCampaign);
                        Log::info("[INBOX-MEMBER-UPDATE] Rol actualizado: $updMember => $updRole en $updCampaign (filas: $updated)");
                        return response()->json(['message' => 'Ok'],200);
                    }
                    // Acción delegada: un administrador remoto modifica el rol en la campaña local.
                    if ($updCampaign !== $me || !MembershipFedi::isCampaignAdmin($me, $sender)) {
                        Log::warning('[INBOX-MEMBER-UPDATE] Admin no autorizado: ' . json_encode($activity));
                        return response()->json(['error' => 'Unauthorized'],403);
                    }
                    $member = Member::where('actor', $me)->where('object', $updMember)->first();
                    if (!$member) {
                        return response()->json(['error' => 'Member not found'],404);
                    }
                    if ($member->status === 'admin' && $updRole !== 'admin') {
                        $admins = Member::where('actor', $me)->where('status', 'admin')->count();
                        if ($admins <= 1) {
                            return response()->json(['error' => 'Cannot remove last admin'],409);
                        }
                    }
                    $member->status = $updRole;
                    $member->save();
                    MembershipFedi::forgetModeratorsCache($me);
                    Log::info("[INBOX-MEMBER-UPDATE-REQUEST] $sender cambió $updMember a $updRole en $me");
                    return response()->json(['message' => 'Ok'],200);
                }
                if (isset($activity['object']['id']))
                {
                    Cache::forget($activity['object']['id']);
                    Cache::put($activity["object"]['id'],$activity["object"],3600*24*30);
                }
                return response()->json(['message' => 'Ok'],200);
            // Tratamos todos estas actividades como de movimientos de miembros de una campaña sin verificar, cuando es necesario
            // que el actor que lo manda está legitimado.
            // Lo dejamos así mientras terminamos los replys, y esto lo haremos después cuando hagamos todo lo de 
            // federar los miembros de las campañas
            case 'Invite':
                $inviteActor = MembershipFedi::idOf($activity['actor'] ?? null);
                $inviteObject = MembershipFedi::idOf($activity['object'] ?? null);
                $me = $this->user->GetActivity()['id'];
                if (!$inviteActor || !$inviteObject) {
                    return response()->json(['error' => 'Invalid Invite'],400);
                }
                // Invitación delegada: un administrador remoto invita en nombre de esta campaña local.
                if ($inviteActor !== $me
                    && MembershipFedi::targetBelongsToActor($activity['target'] ?? null, $me)
                    && MembershipFedi::isCampaignAdmin($me, $inviteActor)) {
                    $existing = Member::where('actor', $me)->where('object', $inviteObject)->first();
                    if (!$existing) {
                        Member::create([
                            'actor' => $me,
                            'object' => $inviteObject,
                            'status' => 'Invite',
                        ]);
                        MembershipFedi::forgetModeratorsCache($me);
                        Log::info("[INBOX-INVITE-REQUEST] $inviteActor invitó a $inviteObject a $me");
                        return response()->json(['message' => 'OK'],202);
                    }
                    Log::info("[INBOX-INVITE-REQUEST] $inviteObject ya existe en $me; se ignora la invitación");
                    return response()->json(['message' => 'OK'],200);
                }
                if ($inviteObject !== $me) {
                    Log::warning('[INBOX-INVITE] Invitación no dirigida a este inbox');
                    return response()->json(['error' => 'Unauthorized'],403);
                }
                if (isset($activity['target']) && !MembershipFedi::targetBelongsToActor($activity['target'], $inviteActor)) {
                    Log::warning('[INBOX-INVITE] target inválido');
                    return response()->json(['error' => 'Invalid target'],400);
                }
                $member = Member::firstOrCreate([
                    'actor' => $inviteActor,
                    'object' => $inviteObject,
                ], [
                    'status' => 'Invite',
                ]);
                if (!$member->wasRecentlyCreated && $member->status !== 'Invite') {
                    // La campaña remota está reinvitando: sincronizamos el estado pendiente.
                    Member::whereKey($member->id)->update(['status' => 'Invite']);
                    $member->status = 'Invite';
                    Log::info('[INBOX-INVITE] Invitación re-sincronizada para ID: ' . $member->id);
                }
                MembershipFedi::forgetModeratorsCache($inviteActor);
                Log::info('[INBOX-INVITE] Member creado/encontrado con ID: ' . $member->id);
                return response()->json(['message' => 'OK'],200);
            case 'Join':
                $joinActor = MembershipFedi::idOf($activity['actor'] ?? null);
                $joinObject = MembershipFedi::idOf($activity['object'] ?? null);
                $me = $this->user->GetActivity()['id'];
                if (!$joinActor || !$joinObject || $joinObject !== $me) {
                    Log::warning('[INBOX-JOIN] Join no dirigido a este inbox');
                    return response()->json(['error' => 'Unauthorized'],403);
                }
                Member::firstOrCreate([
                    'actor' => $joinObject,
                    'object' => $joinActor,
                ], [
                    'status' => 'Join',
                ]);
                MembershipFedi::forgetModeratorsCache($joinObject);
                Log::info("[INBOX-JOIN] Solicitud de $joinActor para $joinObject");
                return response()->json(['message' => 'OK'],200);
            case 'Add':
                $addActor = MembershipFedi::idOf($activity['actor'] ?? null);
                $addObject = MembershipFedi::idOf($activity['object'] ?? null);
                if (!$addActor || !$addObject) {
                    Log::warning('[INBOX-ADD] Actividad Add inválida');
                    return response()->json(['error' => 'Invalid Add'],400);
                }
                $me = $this->user->GetActivity()['id'];
                $addRole = in_array($activity['role'] ?? null, ['admin', 'editor'], true) ? $activity['role'] : 'editor';
                // Añadido delegado: un administrador remoto añade a alguien a esta campaña local.
                if ($addActor !== $me
                    && MembershipFedi::targetBelongsToActor($activity['target'] ?? null, $me)
                    && MembershipFedi::isCampaignAdmin($me, $addActor)) {
                    $member = Member::where('actor', $me)->where('object', $addObject)->first();
                    if (!$member) {
                        $member = new Member(['actor' => $me, 'object' => $addObject, 'status' => $addRole]);
                        $member->save();
                    } elseif (!in_array($member->status, ['admin', 'editor'], true) || $member->status !== $addRole) {
                        $member->status = $addRole;
                        $member->save();
                    }
                    MembershipFedi::forgetModeratorsCache($me);
                    Log::info("[INBOX-ADD-REQUEST] $addActor añadió $addObject a $me (rol $addRole)");
                    return response()->json(['message' => 'OK'],200);
                }
                if (!MembershipFedi::targetBelongsToActor($activity['target'] ?? null, $addActor)) {
                    Log::warning('[INBOX-ADD] Actividad Add inválida');
                    return response()->json(['error' => 'Invalid Add'],400);
                }
                if ($addObject !== $me) {
                    Log::info("[INBOX-ADD] Ignorado: $addObject no es este inbox ($me)");
                    return response()->json(['message' => 'OK'],200);
                }
                $member = Member::firstOrCreate([
                    'actor' => $addActor,
                    'object' => $addObject,
                ], [
                    'status' => $addRole,
                ]);
                if (!$member->wasRecentlyCreated && $member->status !== $addRole) {
                    Member::whereKey($member->id)->update(['status' => $addRole]);
                    $member->status = $addRole;
                }
                MembershipFedi::forgetModeratorsCache($addActor);
                Log::info("[INBOX-ADD] Miembro añadido: $addObject en $addActor (rol: $addRole)");
                return response()->json(['message' => 'OK'],200);
            case 'Remove':
                $remActor = MembershipFedi::idOf($activity['actor'] ?? null);
                $remObject = MembershipFedi::idOf($activity['object'] ?? null);
                if (!$remActor || !$remObject) {
                    Log::warning('[INBOX-REMOVE] Actividad Remove inválida');
                    return response()->json(['error' => 'Invalid Remove'],400);
                }
                $me = $this->user->GetActivity()['id'];
                // Eliminación delegada: un administrador remoto expulsa a alguien de esta campaña local.
                if ($remActor !== $me
                    && MembershipFedi::targetBelongsToActor($activity['target'] ?? null, $me)
                    && MembershipFedi::isCampaignAdmin($me, $remActor)) {
                    $members = Member::where('actor', $me)->where('object', $remObject)->get();
                    if ($members->isEmpty()) {
                        return response()->json(['message' => 'OK'],200);
                    }
                    if ($members->contains(fn ($m) => $m->status === 'admin')) {
                        $admins = Member::where('actor', $me)->where('status', 'admin')->count();
                        if ($admins <= 1) {
                            return response()->json(['error' => 'Cannot remove last admin'],409);
                        }
                    }
                    foreach ($members as $member) {
                        $member->delete();
                    }
                    MembershipFedi::forgetModeratorsCache($me);
                    Log::info("[INBOX-REMOVE-REQUEST] $remActor eliminó $remObject de $me");
                    return response()->json(['message' => 'OK'],200);
                }
                if (!MembershipFedi::targetBelongsToActor($activity['target'] ?? null, $remActor)) {
                    Log::warning('[INBOX-REMOVE] Actividad Remove inválida');
                    return response()->json(['error' => 'Invalid Remove'],400);
                }
                if ($remObject !== $me && $remActor !== $me) {
                    Log::info("[INBOX-REMOVE] Ignorado: $remObject no es este inbox ($me)");
                    return response()->json(['message' => 'OK'],200);
                }
                $deleted = Member::where('actor', $remActor)->where('object', $remObject)->delete();
                MembershipFedi::forgetModeratorsCache($remActor);
                Log::info("[INBOX-REMOVE] Miembro eliminado: $remObject de $remActor (filas: $deleted)");
                return response()->json(['message' => 'OK'],200);
            case 'Leave':
                $leaveActor = MembershipFedi::idOf($activity['actor'] ?? null);
                $leaveObject = MembershipFedi::idOf($activity['object'] ?? null);
                $me = $this->user->GetActivity()['id'];
                if (!$leaveActor || !$leaveObject || $leaveObject !== $me) {
                    Log::warning('[INBOX-LEAVE] Leave no dirigido a este inbox');
                    return response()->json(['error' => 'Unauthorized'],403);
                }
                $deleted = Member::where('actor', $leaveObject)->where('object', $leaveActor)->delete();
                MembershipFedi::forgetModeratorsCache($leaveObject);
                Log::info("[INBOX-LEAVE] $leaveActor salió de $leaveObject (filas: $deleted)");
                return response()->json(['message' => 'OK'],200);
            case 'Dislike':
                Log::info("inbox dislike (pendiente de implementear)");
                return response()->json(['message' => 'OK'],200);
            default:
                Log::info('Unknown activity type root: ' . $activity['type']);
                Log::info(print_r($activity,1));
                Log::error("esto no es normal234323");
                #throw new \Exception('no es normal');
                return response()->json(['message' => 'Unknow activity '.$activity['type']],501);                
        }
        Log::info('fin Inbox');
        Log::error('Aquí no deberíamos llegar nunca, debemos devolver siempre una respuesta http');
        return true;
    }
    
    public function GetReplys($id)
    {
        // xxxxxxxxxxxxxxxxxxxxxxx
        // dato el id de un objeto, saca todas las replies
        // tiene que mirar en la colección y comparar con nuestra base de datos
        $list=Reply::where('object',$id)->orderBy('id','desc')->get();
        $idsr=[];
        foreach ($list as $v)
        {
            $idsr[]=$v->reply;
            #Log::info(print_R($v,1));
        }
        $object=$this->GetObjectByUrl($id);
        if (!(isset($object['replies']))) return [];
        $object=$object['replies'];
        if (is_array($object)) $object=$object['id'];
        $listb=$this->GetListCollection($object);
        $listb=array_reverse($listb);
        $sincronizado=true;
        foreach ($listb as $v)
        {   
            if (is_array($v)) $v=$v['id'];
            if (!in_array($v,$idsr))
            {
                $sincronizado=false;
                Log::info("Añado a colección de replys $v de $id que no lo teníamos");
                Reply::firstOrCreate([
                  'object'=>$id,  
                  'reply'=>$v
                ]);
            }
        }
        if (!$sincronizado)
        {
            $list=Reply::where('object',$id)->orderBy('id','desc')->get();
            $new=[];
            foreach ($list as $v)
            {
                $new[]=$v->reply;
            }
            $list=$new;
        }
        return $idsr;
    }



    public function EnviarActividadPOST($json,$inbox)
    {
        if(!\p3k\url\is_url($inbox)) return false; 
        $headers = HTTPSignature::sign($this->user, $json, $inbox);
        $ch = curl_init($inbox);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        curl_setopt($ch, CURLOPT_HEADER, true);
        $response = curl_exec($ch);
        $response=json_decode($response, true);
        $codigo=curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return $codigo;
    }

    public function GetUrlFirmado($url)
    {
        if(!\p3k\url\is_url($url)) return false; 
        if (!($this->user))
        {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HEADER, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'patalata.net');
            $date = new DateTime('UTC');
            $headers = [
                'Accept: application/activity+json, application/ld+json, application/json',
            ];
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            $response = curl_exec($ch);
        }
        else
        {
	        $headers = HTTPSignature::sign($this->user, false, $url);
	        $ch = curl_init($url);
	        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
	        curl_setopt($ch, CURLOPT_USERAGENT, 'patalata.net');
	        curl_setopt($ch, CURLOPT_HEADER, true);
	        $response = curl_exec($ch);
        }
        if (curl_errno($ch)) {
                $codigo=curl_getinfo($ch, CURLINFO_HTTP_CODE);
                return ['error'=>curl_error($ch),'errorhttp'=>$codigo,'errorcurl'=>curl_errno($ch)];
        }
        curl_close($ch);
        list($responseHeaders, $responseBody) = explode("\r\n\r\n", $response, 2);
        $codigo=curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $res=json_decode($responseBody,1);
        if (is_array($res))
        {
            if (!(array_is_list($res)))
                $res['codhttp']=$codigo;
            return $res;
        }
        return ['error'=>"$url no es un application/activity+json",'res'=>$responseBody,'codhttp'=>'8010'];
    }


    static function limpiarHtml($html)
    {
        // Configurar HTMLPurifier
        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.SafeIframe', true);
        $config->set('HTML.SafeEmbed', true);
        $config->set('HTML.SafeObject', true);
        #$config->set('HTML.Allowed', 'p,b,strong,i,em,a[href|title|target],img[src|alt|title|width|height],ul,ol,li,br,span[style],h1,h2,h3,h4,h5,h6,blockquote,pre,code,table,thead,tbody,tr,td,th,video[src|type|width|height|controls|autoplay],audio[src|type|controls],iframe[src|width|height|frameborder|allowfullscreen]');
        $config->set('HTML.Allowed', 'p,b,strong,i,em,a[href|title|target],img[src|alt|title|width|height],ul,ol,li,br,span[style],h1,h2,h3,h4,h5,h6,blockquote,pre,code,table,thead,tbody,tr,td,th');
        $config->set('Attr.AllowedFrameTargets', ['_blank']); // Permitir abrir enlaces en otra ventana

        // Instanciar HTMLPurifier
        $purifier = new HTMLPurifier($config);
        $purifiedHtml = $purifier->purify($html);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $purifiedHtml);
        $links = $dom->getElementsByTagName('a');
        foreach ($links as $link) 
        {
            $link->setAttribute('target', '_blank');
        }
        return $dom->saveHTML($dom->documentElement);    
    }

    static function IsLocal($url)
    {
        if (parse_url($url, PHP_URL_HOST) == parse_url(env('APP_URL'), PHP_URL_HOST))
            return true;
        else
            return false;
    }

    public function like($id)
    {
        // esta función está obsoleta
        $actor=$this->user->GetActivity()['id'];
        $obj=$this->GetObjectByUrl($id);
        if (isset($obj['error']))
        {
            Log::info("error: ".print_r($obj,1));
            return false;
        }
        $activity=[
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => route('activitypub.actor', ['slug' => $this->user->slug]).'/'.$id,
            'type' => 'Like',
            'actor' => $actor,
            'object' => $id
        ];
        $activity=json_encode($activity);
        $response=$this->EnviarActividadPOST($activity,$obj['inbox']);
        if (((string)$response)[0]!='2')
        {
            return false;
        }
        $like=new Like();
        $like->actor=$actor;
        $like->object=$id;
        $like->save();
        return true;
    }


}

