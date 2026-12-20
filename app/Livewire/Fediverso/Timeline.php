<?php

namespace App\Livewire\Fediverso;

use Livewire\Component;
use Illuminate\Support\Facades\Log;

use App\ActivityPub\ActivityPub;
use App\Models\Timeline as TL;

class Timeline extends Component
{
    public $timeline=false;
    public $user=null;
    public $actor=null;
    public $nuevas=0;
    public $nuevaslist=[];
    public $primero=false;
    public $serial=0;
    public $siguienteprimero=false;
    public $numactividades=20;
    public $ultimo=0;
    public $numactor=20;
    protected $ap;

    protected $listeners = ['loadMore'];

    public function __construct()
    {
        $this->user = ActivityPub::GetIdentidad();
        $this->ap = new ActivityPub($this->user);
    }

        private function permitida($a): bool
    {
        if (!is_array($a) || empty($a['id'])) return false;
        $actor = $a['attributedTo'] ?? ($a['actor'] ?? null);
        if (is_array($actor)) $actor = $actor['id'] ?? (is_string($actor[0] ?? null) ? $actor[0] : null);
        return !\App\Models\ModerationRule::hidesPost($a['id'], is_string($actor) ? $actor : null);
    }

public function mount($actor=false)
    {
        if ($actor)
        {
            $this->user=false;
            $this->actor=$actor;
            return;
        }
        $this->user=$this->ap->user;
    }

    public function loadMore()
    {
        if ($this->actor)
        {
            $this->numactor=$this->numactor+20;
            $outbox=(array)$this->ap->GetColeccion($this->actor['outbox'],false,$this->numactor);
            foreach ($outbox as $k=>$v)
            {
                if (is_string($v)) 
                    $a=$this->ap->GetObjectByUrl($v);
                else
                    $a=$v;

                if (isset($a['id']) && $this->permitida($a))
                    $this->timeline[]=['id'=>$a['id'],'serial'=>$this->serial,'act'=>$a];

            }
        }
        if ($this->user)
        {
            $this->ap = new ActivityPub($this->user);
            $list=TL::where('user',$this->user->GetActivity()['id'])->where('id','<', $this->ultimo)->orderBy('id', 'desc')->take(50)->get();
            foreach ($list as $item)
            {
                $a=$this->ap->GetObjectByUrl($item->activity);
                if (isset($a['id']) && $this->permitida($a))
                {
                    $this->timeline[]=['id'=>$a['id'],'serial'=>$this->serial,'act'=>$a];
                }
            }
            if (count($list)>0) $this->ultimo=$item->id;
        }
    }

    public function VerNuevas()
    {
        if (count($this->nuevaslist)>0)
        {
            $this->timeline=$this->nuevaslist+$this->timeline;
            $max=$this->nuevas+20;
            if (count($this->timeline)>$max) $this->timeline=array_slice($this->timeline,0,$max);
            $this->nuevaslist=[];
            $this->nuevas=0;
            $this->serial++;
            $this->primero=$this->siguienteprimero;
        }
    }

    public function Nuevas()
    {
        if ($this->actor)
        {
            $this->nuevas=0;

        }
        if ($this->user)
        if ($this->primero)
        {
            # nº nuevas, count
            $list=TL::where('user',$this->user->GetActivity()['id'])->where('id','>', $this->primero->id)->count();
            if ($list>0)
            {
                $this->siguienteprimero=false;
                $this->nuevas=$list;
                $list=TL::where('user',$this->user->GetActivity()['id'])->where('id','>', $this->primero->id)->orderBy('id', 'desc')->get();
                $this->nuevaslist=[];
                $this->ap = new ActivityPub($this->user);
                foreach ($list as $item)
                {
                    if ($this->siguienteprimero===false) $this->siguienteprimero=$item;
                    $a=$this->ap->GetObjectByUrl($item->activity);
                    if (isset($a['id']) && $this->permitida($a))
                    {
                        $this->nuevaslist[]=['id'=>$a['id'],'serial'=>$this->serial,'act'=>$a];
                    }
                    $this->nuevas=count($this->nuevaslist);
                }
            }
        }
    }

    public function loadPosts()    
    {
        $this->ap = new ActivityPub(ActivityPub::GetIdentidad());
        if ($this->actor)
        {
            $u=ActivityPub::GetIdentidad();
            $outbox=(array)$this->ap->GetColeccion($this->actor['outbox'],false,3);
            Log::info("outbox devuelto ".count($outbox));
            $this->timeline=[];
            foreach ($outbox as $k=>$v)
            {
                if (is_string($v)) 
                    $a=$this->ap->GetObjectByUrl($v);
                else
                    $a=$v;
                if (isset($a['id']) && $this->permitida($a))
                    $this->timeline[]=['id'=>$a['id'],'serial'=>$this->serial,'act'=>$a];

            }
            Log::info(" timeline final ".count($this->timeline));
        }
        if ($this->user)
        {
            $this->primero=false;
            $list=TL::where('user',$this->user->GetActivity()['id'])->orderBy('id','desc')->take($this->numactividades)->get();
            $this->timeline=[];
            foreach ($list as $item)
            {
                if ($this->primero===false) $this->primero=$item;
                $a=$this->ap->GetObjectByUrl($item->activity);
                if (isset($a['id']) && $this->permitida($a))
                {
                    $this->timeline[]=['id'=>$a['id'],'serial'=>$this->serial,'act'=>$a];
                }
            }
            if (isset($item))
                $this->ultimo=$item->id;
        }
        $this->serial++;
    }
    public function render()
    {
        return view('livewire.fediverso.timeline', ['timeline' => $this->timeline,'nuevas' => $this->nuevas,'serial' => $this->serial]);
    }
}
