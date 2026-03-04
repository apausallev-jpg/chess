<?php
session_start();

// ─────────────────────────────────────────────
//  PIECE DATA
// ─────────────────────────────────────────────
$GLYPHS = [
  'wK'=>'♔','wQ'=>'♕','wR'=>'♖','wB'=>'♗','wN'=>'♘','wP'=>'♙',
  'bK'=>'♚','bQ'=>'♛','bR'=>'♜','bB'=>'♝','bN'=>'♞','bP'=>'♟',
];
$PIECE_VALUES = ['P'=>100,'N'=>320,'B'=>330,'R'=>500,'Q'=>900,'K'=>20000];

// Piece-square tables (white perspective, index 0 = rank 8)
$PST = [
  'P'=>[ 0,0,0,0,0,0,0,0, 50,50,50,50,50,50,50,50, 10,10,20,30,30,20,10,10, 5,5,10,25,25,10,5,5, 0,0,0,20,20,0,0,0, 5,-5,-10,0,0,-10,-5,5, 5,10,10,-20,-20,10,10,5, 0,0,0,0,0,0,0,0 ],
  'N'=>[ -50,-40,-30,-30,-30,-30,-40,-50, -40,-20,0,0,0,0,-20,-40, -30,0,10,15,15,10,0,-30, -30,5,15,20,20,15,5,-30, -30,0,15,20,20,15,0,-30, -30,5,10,15,15,10,5,-30, -40,-20,0,5,5,0,-20,-40, -50,-40,-30,-30,-30,-30,-40,-50 ],
  'B'=>[ -20,-10,-10,-10,-10,-10,-10,-20, -10,0,0,0,0,0,0,-10, -10,0,5,10,10,5,0,-10, -10,5,5,10,10,5,5,-10, -10,0,10,10,10,10,0,-10, -10,10,10,10,10,10,10,-10, -10,5,0,0,0,0,5,-10, -20,-10,-10,-10,-10,-10,-10,-20 ],
  'R'=>[ 0,0,0,0,0,0,0,0, 5,10,10,10,10,10,10,5, -5,0,0,0,0,0,0,-5, -5,0,0,0,0,0,0,-5, -5,0,0,0,0,0,0,-5, -5,0,0,0,0,0,0,-5, -5,0,0,0,0,0,0,-5, 0,0,0,5,5,0,0,0 ],
  'Q'=>[ -20,-10,-10,-5,-5,-10,-10,-20, -10,0,0,0,0,0,0,-10, -10,0,5,5,5,5,0,-10, -5,0,5,5,5,5,0,-5, 0,0,5,5,5,5,0,-5, -10,5,5,5,5,5,0,-10, -10,0,5,0,0,0,0,-10, -20,-10,-10,-5,-5,-10,-10,-20 ],
  'K'=>[ -30,-40,-40,-50,-50,-40,-40,-30, -30,-40,-40,-50,-50,-40,-40,-30, -30,-40,-40,-50,-50,-40,-40,-30, -30,-40,-40,-50,-50,-40,-40,-30, -20,-30,-30,-40,-40,-30,-30,-20, -10,-20,-20,-20,-20,-20,-20,-10, 20,20,0,0,0,0,20,20, 20,30,10,0,0,10,30,20 ],
];

// ─────────────────────────────────────────────
//  BOARD SETUP
// ─────────────────────────────────────────────
function initialBoard(): array {
  return [
    ['bR','bN','bB','bQ','bK','bB','bN','bR'],
    ['bP','bP','bP','bP','bP','bP','bP','bP'],
    ['','','','','','','',''],['','','','','','','',''],
    ['','','','','','','',''],['','','','','','','',''],
    ['wP','wP','wP','wP','wP','wP','wP','wP'],
    ['wR','wN','wB','wQ','wK','wB','wN','wR'],
  ];
}

function freshGame(string $mode='2p', string $diff='medium'): array {
  return [
    'board'=>initialBoard(),'turn'=>'w','selected'=>null,'legalMoves'=>[],
    'lastFrom'=>null,'lastTo'=>null,
    'castling'=>['wK'=>true,'wQR'=>true,'wKR'=>true,'bK'=>true,'bQR'=>true,'bKR'=>true],
    'enPassant'=>null,'history'=>[],'status'=>'playing','promotion'=>null,
    'captured'=>['w'=>[],'b'=>[]],'mode'=>$mode,'difficulty'=>$diff,'playerColor'=>'w',
  ];
}

// ─────────────────────────────────────────────
//  HELPERS
// ─────────────────────────────────────────────
function pieceColor(string $p): string { return $p===''?'':$p[0]; }
function pieceType(string $p): string  { return $p===''?'':$p[1]; }
function opp(string $c): string        { return $c==='w'?'b':'w'; }
function inBounds(int $r,int $c): bool { return $r>=0&&$r<8&&$c>=0&&$c<8; }
function alg(int $r,int $c): string    { return chr(ord('a')+$c).(8-$r); }

// ─────────────────────────────────────────────
//  MOVE GENERATION
// ─────────────────────────────────────────────
function rawMoves(array $b,int $r,int $c,?array $ep,array $cas): array {
  $p=$b[$r][$c]; if($p==='') return [];
  $col=pieceColor($p); $t=pieceType($p); $op=opp($col); $mv=[];
  $slide=function(array $dirs) use($b,$r,$c,$col,$op,&$mv){
    foreach($dirs as [$dr,$dc]){ $nr=$r+$dr;$nc=$c+$dc;
      while(inBounds($nr,$nc)){ $x=$b[$nr][$nc];
        if($x===''){$mv[]=[$nr,$nc];}elseif(pieceColor($x)===$op){$mv[]=[$nr,$nc];break;}else break;
        $nr+=$dr;$nc+=$dc; } }
  };
  switch($t){
    case 'P':
      $d=($col==='w')?-1:1; $s=($col==='w')?6:1;
      if(inBounds($r+$d,$c)&&$b[$r+$d][$c]===''){
        $mv[]=[$r+$d,$c];
        if($r===$s&&$b[$r+2*$d][$c]==='') $mv[]=[$r+2*$d,$c];
      }
      foreach([-1,1] as $dc){ $nr=$r+$d;$nc=$c+$dc;
        if(inBounds($nr,$nc)){
          if($b[$nr][$nc]!==''&&pieceColor($b[$nr][$nc])===$op) $mv[]=[$nr,$nc];
          if($ep&&$ep[0]===$nr&&$ep[1]===$nc) $mv[]=[$nr,$nc,'ep'];
        }
      } break;
    case 'N':
      foreach([[-2,-1],[-2,1],[-1,-2],[-1,2],[1,-2],[1,2],[2,-1],[2,1]] as [$dr,$dc]){
        $nr=$r+$dr;$nc=$c+$dc;
        if(inBounds($nr,$nc)&&pieceColor($b[$nr][$nc])!==$col) $mv[]=[$nr,$nc];
      } break;
    case 'B': $slide([[-1,-1],[-1,1],[1,-1],[1,1]]); break;
    case 'R': $slide([[-1,0],[1,0],[0,-1],[0,1]]); break;
    case 'Q': $slide([[-1,-1],[-1,1],[1,-1],[1,1],[-1,0],[1,0],[0,-1],[0,1]]); break;
    case 'K':
      foreach([[-1,-1],[-1,0],[-1,1],[0,-1],[0,1],[1,-1],[1,0],[1,1]] as [$dr,$dc]){
        $nr=$r+$dr;$nc=$c+$dc;
        if(inBounds($nr,$nc)&&pieceColor($b[$nr][$nc])!==$col) $mv[]=[$nr,$nc];
      }
      $kr=($col==='w')?7:0;
      if($r===$kr&&$c===4){
        if($cas[$col.'KR']&&$b[$kr][5]===''&&$b[$kr][6]==='') $mv[]=[$kr,6,'castle-k'];
        if($cas[$col.'QR']&&$b[$kr][3]===''&&$b[$kr][2]===''&&$b[$kr][1]==='') $mv[]=[$kr,2,'castle-q'];
      } break;
  }
  return $mv;
}

function isAttacked(array $b,int $r,int $c,string $by): bool {
  $nc=['wK'=>false,'wQR'=>false,'wKR'=>false,'bK'=>false,'bQR'=>false,'bKR'=>false];
  for($rr=0;$rr<8;$rr++) for($cc=0;$cc<8;$cc++){
    $p=$b[$rr][$cc]; if($p===''||pieceColor($p)!==$by) continue;
    foreach(rawMoves($b,$rr,$cc,null,$nc) as $m) if($m[0]===$r&&$m[1]===$c) return true;
  } return false;
}

function findKing(array $b,string $col): array {
  for($r=0;$r<8;$r++) for($c=0;$c<8;$c++) if($b[$r][$c]===$col.'K') return [$r,$c];
  return [-1,-1];
}

function applyMove(array $b,int $fr,int $fc,int $tr,int $tc,?string $sp=null,?string $promo=null): array {
  $p=$b[$fr][$fc]; $col=pieceColor($p); $t=pieceType($p);
  $b[$tr][$tc]=($t==='P'&&$promo)?$col.$promo:$p; $b[$fr][$fc]='';
  if($sp==='ep'){ $cr=($col==='w')?$tr+1:$tr-1; $b[$cr][$tc]=''; }
  if($sp==='castle-k'){ $b[$tr][$tc-1]=$b[$tr][7];$b[$tr][7]=''; }
  if($sp==='castle-q'){ $b[$tr][$tc+1]=$b[$tr][0];$b[$tr][0]=''; }
  return $b;
}

function legalMoves(array $b,int $r,int $c,?array $ep,array $cas): array {
  $p=$b[$r][$c]; if($p==='') return [];
  $col=pieceColor($p); $legal=[];
  foreach(rawMoves($b,$r,$c,$ep,$cas) as $m){
    [$tr,$tc]=$m; $sp=$m[2]??null;
    if($sp==='castle-k'&&(isAttacked($b,$r,$c,opp($col))||isAttacked($b,$r,5,opp($col))||isAttacked($b,$r,6,opp($col)))) continue;
    if($sp==='castle-q'&&(isAttacked($b,$r,$c,opp($col))||isAttacked($b,$r,3,opp($col))||isAttacked($b,$r,2,opp($col)))) continue;
    $nb=applyMove($b,$r,$c,$tr,$tc,$sp);
    [$kr,$kc]=findKing($nb,$col);
    if(!isAttacked($nb,$kr,$kc,opp($col))) $legal[]=$m;
  } return $legal;
}

function hasAnyLegal(array $b,string $col,?array $ep,array $cas): bool {
  for($r=0;$r<8;$r++) for($c=0;$c<8;$c++){
    if(pieceColor($b[$r][$c])!==$col) continue;
    if(legalMoves($b,$r,$c,$ep,$cas)) return true;
  } return false;
}

function computeStatus(array $b,string $turn,?array $ep,array $cas): string {
  [$kr,$kc]=findKing($b,$turn); $inChk=isAttacked($b,$kr,$kc,opp($turn));
  $hasL=hasAnyLegal($b,$turn,$ep,$cas);
  if(!$hasL) return $inChk?'checkmate':'stalemate';
  return $inChk?'check':'playing';
}

function moveNotation(array $e): string {
  ['piece'=>$p,'from'=>$from,'to'=>$to,'capture'=>$cap,'special'=>$sp,'promo'=>$pr]=$e;
  $t=pieceType($p);
  if($sp==='castle-k') return 'O-O'; if($sp==='castle-q') return 'O-O-O';
  $n=''; if($t!=='P') $n.=$t;
  if($cap||$sp==='ep'){ if($t==='P') $n.=$from[0]; $n.='x'; }
  $n.=$to; if($pr) $n.='='.$pr; return $n;
}

// ─────────────────────────────────────────────
//  AI ENGINE  (minimax + alpha-beta pruning)
// ─────────────────────────────────────────────
function evalBoard(array $b): int {
  global $PIECE_VALUES,$PST; $score=0;
  for($r=0;$r<8;$r++) for($c=0;$c<8;$c++){
    $p=$b[$r][$c]; if($p==='') continue;
    $col=pieceColor($p); $t=pieceType($p);
    $val=$PIECE_VALUES[$t]??0;
    $idx=($col==='w')?$r*8+$c:(7-$r)*8+$c;
    $pst=$PST[$t][$idx]??0;
    $score+=($col==='w')?($val+$pst):-($val+$pst);
  } return $score;
}

function getAllMoves(array $b,string $col,?array $ep,array $cas): array {
  $all=[];
  for($r=0;$r<8;$r++) for($c=0;$c<8;$c++){
    if(pieceColor($b[$r][$c])!==$col) continue;
    foreach(legalMoves($b,$r,$c,$ep,$cas) as $m) $all[]=[$r,$c,$m[0],$m[1],$m[2]??null];
  } return $all;
}

function minimax(array $b,int $depth,int $alpha,int $beta,bool $max,?array $ep,array $cas,string $turn): int {
  if($depth===0) return evalBoard($b);
  $moves=getAllMoves($b,$turn,$ep,$cas);
  if(empty($moves)){ [$kr,$kc]=findKing($b,$turn); return isAttacked($b,$kr,$kc,opp($turn))?($max?-99999:99999):0; }
  if($max){
    $best=-PHP_INT_MAX;
    foreach($moves as [$fr,$fc,$tr,$tc,$sp]){
      $nb=applyMove($b,$fr,$fc,$tr,$tc,$sp);
      $pt=pieceType($b[$fr][$fc]);
      if($pt==='P'&&($tr===0||$tr===7)) $nb[$tr][$tc]=pieceColor($b[$fr][$fc]).'Q';
      $nep=null; if($pt==='P'&&abs($tr-$fr)===2) $nep=[($fr+$tr)/2,$tc];
      $v=minimax($nb,$depth-1,$alpha,$beta,false,$nep,$cas,opp($turn));
      $best=max($best,$v); $alpha=max($alpha,$v); if($beta<=$alpha) break;
    } return $best;
  } else {
    $best=PHP_INT_MAX;
    foreach($moves as [$fr,$fc,$tr,$tc,$sp]){
      $nb=applyMove($b,$fr,$fc,$tr,$tc,$sp);
      $pt=pieceType($b[$fr][$fc]);
      if($pt==='P'&&($tr===0||$tr===7)) $nb[$tr][$tc]=pieceColor($b[$fr][$fc]).'Q';
      $nep=null; if($pt==='P'&&abs($tr-$fr)===2) $nep=[($fr+$tr)/2,$tc];
      $v=minimax($nb,$depth-1,$alpha,$beta,true,$nep,$cas,opp($turn));
      $best=min($best,$v); $beta=min($beta,$v); if($beta<=$alpha) break;
    } return $best;
  }
}

function getBestMove(array $b,string $col,?array $ep,array $cas,string $diff): ?array {
  $depth=match($diff){'easy'=>1,'hard'=>3,default=>2};
  $moves=getAllMoves($b,$col,$ep,$cas); if(empty($moves)) return null;
  shuffle($moves);
  if($diff==='easy'&&rand(0,9)<5) return $moves[0]; // easy is partly random
  $max=($col==='w'); $bestVal=$max?-PHP_INT_MAX:PHP_INT_MAX; $bestMove=null;
  foreach($moves as $m){
    [$fr,$fc,$tr,$tc,$sp]=$m;
    $nb=applyMove($b,$fr,$fc,$tr,$tc,$sp);
    $pt=pieceType($b[$fr][$fc]);
    if($pt==='P'&&($tr===0||$tr===7)) $nb[$tr][$tc]=$col.'Q';
    $nep=null; if($pt==='P'&&abs($tr-$fr)===2) $nep=[($fr+$tr)/2,$tc];
    $v=minimax($nb,$depth-1,-PHP_INT_MAX,PHP_INT_MAX,!$max,$nep,$cas,opp($col));
    if($max?($v>$bestVal):($v<$bestVal)){ $bestVal=$v; $bestMove=$m; }
  } return $bestMove;
}

// ─────────────────────────────────────────────
//  APPLY MOVE TO GAME STATE
// ─────────────────────────────────────────────
function applyGameMove(array &$g,int $fr,int $fc,int $tr,int $tc,?string $sp,?string $promo=null): void {
  $b=&$g['board']; $p=$b[$fr][$fc]; $col=pieceColor($p); $t=pieceType($p);
  if($t==='K'){ $g['castling'][$col.'K']=false;$g['castling'][$col.'KR']=false;$g['castling'][$col.'QR']=false; }
  if($t==='R'){ if($fc===0)$g['castling'][$col.'QR']=false; if($fc===7)$g['castling'][$col.'KR']=false; }
  $cap='';
  if($sp==='ep'){ $cr=($col==='w')?$tr+1:$tr-1; $cap=$b[$cr][$tc]; }
  else { $cap=$b[$tr][$tc]; }
  if($cap!==''){
    $g['captured'][$col][]=$cap; $op=opp($col);
    if(pieceType($cap)==='R'){
      if($tr===0&&$tc===0)$g['castling'][$op.'QR']=false; if($tr===0&&$tc===7)$g['castling'][$op.'KR']=false;
      if($tr===7&&$tc===0)$g['castling'][$op.'QR']=false; if($tr===7&&$tc===7)$g['castling'][$op.'KR']=false;
    }
  }
  $g['enPassant']=null;
  if($t==='P'&&abs($tr-$fr)===2) $g['enPassant']=[($fr+$tr)/2,$tc];
  $g['board']=applyMove($b,$fr,$fc,$tr,$tc,$sp,$promo);
  $g['lastFrom']=[$fr,$fc]; $g['lastTo']=[$tr,$tc];
  $g['history'][]=['piece'=>$p,'from'=>alg($fr,$fc),'to'=>alg($tr,$tc),'capture'=>$cap!=='','special'=>$sp,'promo'=>$promo];
}

function doAiMove(array &$g): void {
  $bm=getBestMove($g['board'],$g['turn'],$g['enPassant'],$g['castling'],$g['difficulty']);
  if(!$bm) return;
  [$fr,$fc,$tr,$tc,$sp]=$bm;
  applyGameMove($g,$fr,$fc,$tr,$tc,$sp);
  // Auto-promote AI to queen
  $pt=pieceType($g['board'][$tr][$tc]); $pc=pieceColor($g['board'][$tr][$tc]);
  if($pt==='P'&&($tr===0||$tr===7)){
    $g['board'][$tr][$tc]=$pc.'Q';
    if($g['history']){ $last=&$g['history'][count($g['history'])-1]; $last['promo']='Q'; }
  }
  $g['turn']=opp($g['turn']);
  $g['status']=computeStatus($g['board'],$g['turn'],$g['enPassant'],$g['castling']);
}

// ─────────────────────────────────────────────
//  SESSION
// ─────────────────────────────────────────────
if(!isset($_SESSION['chess'])) $_SESSION['chess']=['mode'=>null];
$game=&$_SESSION['chess'];

// ─────────────────────────────────────────────
//  POST HANDLER
// ─────────────────────────────────────────────
$action=$_POST['action']??'';

if($action==='start_game'){
  $m=$_POST['mode']==='ai'?'ai':'2p';
  $d=$_POST['difficulty']??'medium'; if(!in_array($d,['easy','medium','hard'])) $d='medium';
  $_SESSION['chess']=freshGame($m,$d); $game=&$_SESSION['chess'];
}
elseif($action==='new_game'){
  $_SESSION['chess']=freshGame($game['mode']??'2p',$game['difficulty']??'medium'); $game=&$_SESSION['chess'];
}
elseif($action==='change_mode'){
  $_SESSION['chess']=['mode'=>null]; $game=&$_SESSION['chess'];
}
elseif($action==='promote'&&isset($game['promotion'])){
  $pc=strtoupper($_POST['piece']??'Q'); if(!in_array($pc,['Q','R','B','N'])) $pc='Q';
  [$pr,$pcc]=$game['promotion']; $col=pieceColor($game['board'][$pr][$pcc]);
  $game['board'][$pr][$pcc]=$col.$pc; $game['promotion']=null;
  if($game['history']){ $last=&$game['history'][count($game['history'])-1]; $last['promo']=$pc; }
  $game['turn']=opp($game['turn']);
  $game['status']=computeStatus($game['board'],$game['turn'],$game['enPassant'],$game['castling']);
  if($game['mode']==='ai'&&$game['turn']!==$game['playerColor']&&in_array($game['status'],['playing','check']))
    doAiMove($game);
}
elseif($action==='click'&&isset($game['board'])&&in_array($game['status'],['playing','check'])){
  $r=(int)$_POST['r']; $c=(int)$_POST['c'];
  $turn=$game['turn']; $sel=$game['selected'];
  $humanTurn=($game['mode']==='2p')||($turn===$game['playerColor']);
  if($humanTurn){
    if($sel){
      $moved=false;
      foreach($game['legalMoves'] as $m){
        if($m[0]===$r&&$m[1]===$c){
          $sp=$m[2]??null; $fr=$sel[0]; $fc=$sel[1];
          $pt=pieceType($game['board'][$fr][$fc]); $pc=pieceColor($game['board'][$fr][$fc]);
          applyGameMove($game,$fr,$fc,$r,$c,$sp);
          $promoRow=($pc==='w')?0:7;
          if($pt==='P'&&$r===$promoRow){ $game['promotion']=[$r,$c]; $game['selected']=null; $game['legalMoves']=[]; $moved=true; break; }
          $game['turn']=opp($turn);
          $game['status']=computeStatus($game['board'],$game['turn'],$game['enPassant'],$game['castling']);
          $game['selected']=null; $game['legalMoves']=[];
          if($game['mode']==='ai'&&$game['turn']!==$game['playerColor']&&in_array($game['status'],['playing','check']))
            doAiMove($game);
          $moved=true; break;
        }
      }
      if(!$moved){
        if($game['board'][$r][$c]!==''&&pieceColor($game['board'][$r][$c])===$turn){
          $game['selected']=[$r,$c]; $game['legalMoves']=legalMoves($game['board'],$r,$c,$game['enPassant'],$game['castling']);
        } else { $game['selected']=null; $game['legalMoves']=[]; }
      }
    } else {
      if($game['board'][$r][$c]!==''&&pieceColor($game['board'][$r][$c])===$turn){
        $game['selected']=[$r,$c]; $game['legalMoves']=legalMoves($game['board'],$r,$c,$game['enPassant'],$game['castling']);
      }
    }
  }
}
if($_SERVER['REQUEST_METHOD']==='POST'){ header('Location: '.$_SERVER['PHP_SELF']); exit; }

// ─────────────────────────────────────────────
//  DISPLAY PREP
// ─────────────────────────────────────────────
$inLobby=!isset($game['board']);
$board=$game['board']??null; $turn=$game['turn']??'w';
$selected=$game['selected']??null; $legalSet=[];
foreach($game['legalMoves']??[] as $m) $legalSet[$m[0].','.$m[1]]=true;
$lastFrom=$game['lastFrom']??null; $lastTo=$game['lastTo']??null;
$status=$game['status']??'playing'; $history=$game['history']??[];
$promotion=$game['promotion']??null; $captured=$game['captured']??['w'=>[],'b'=>[]];
$mode=$game['mode']??'2p'; $difficulty=$game['difficulty']??'medium';
$playerColor=$game['playerColor']??'w';
$checkSquare=null;
if(in_array($status,['check','checkmate'])) $checkSquare=findKing($board??[],$turn);
$moveRows=[];
for($i=0;$i<count($history);$i+=2)
  $moveRows[]=['num'=>intdiv($i,2)+1,'white'=>moveNotation($history[$i]),'black'=>isset($history[$i+1])?moveNotation($history[$i+1]):''];

function capturedStr(array $pieces): string {
  global $GLYPHS; $order=['Q'=>5,'R'=>3,'B'=>2,'N'=>2,'P'=>1];
  usort($pieces,fn($a,$b)=>($order[pieceType($b)]??0)-($order[pieceType($a)]??0));
  return implode('',array_map(fn($p)=>$GLYPHS[$p]??'',$pieces));
}

$statusMsg=['playing'=>($turn==='w'?'♔ White':'♚ Black').' to move','check'=>($turn==='w'?'♔ White':'♚ Black').' is in check!','checkmate'=>($turn==='w'?'♚ Black':'♔ White').' wins by checkmate!','stalemate'=>'Stalemate – Draw!'];
$statusCls=match($status){'check'=>'check','checkmate'=>'checkmate','stalemate'=>'stalemate',default=>''};
$modeLabel=($mode==='ai')?'🤖 vs AI · '.ucfirst($difficulty):'👥 Two Players';
$isHumanTurn=($mode==='2p')||($turn===$playerColor);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Chess</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>

<?php if($inLobby): ?>
<!-- ══════════════════  LOBBY  ══════════════════ -->
<div class="lobby-wrapper">
  <div class="lobby-card">
    <div class="lobby-crown">♛</div>
    <h1 class="lobby-title">Chess</h1>
    <p class="lobby-sub">Select your game mode to begin</p>

    <form method="post" id="lf">
      <input type="hidden" name="action" value="start_game">

      <div class="mode-cards">
        <label class="mode-card selected">
          <input type="radio" name="mode" value="2p" checked>
          <div class="mode-card-inner">
            <span class="mode-icon">👥</span>
            <span class="mode-name">Two Players</span>
            <span class="mode-desc">Pass &amp; play locally</span>
          </div>
        </label>
        <label class="mode-card">
          <input type="radio" name="mode" value="ai">
          <div class="mode-card-inner">
            <span class="mode-icon">🤖</span>
            <span class="mode-name">vs Computer</span>
            <span class="mode-desc">Challenge the AI engine</span>
          </div>
        </label>
      </div>

      <div class="difficulty-row" id="dr" style="display:none">
        <span class="diff-label">Difficulty</span>
        <div class="diff-btns">
          <label class="diff-btn"><input type="radio" name="difficulty" value="easy"> Easy</label>
          <label class="diff-btn active"><input type="radio" name="difficulty" value="medium" checked> Medium</label>
          <label class="diff-btn"><input type="radio" name="difficulty" value="hard"> Hard</label>
        </div>
      </div>

      <button type="submit" class="btn-start">Start Game →</button>
    </form>
  </div>
</div>

<script>
(function(){
  var modes=document.querySelectorAll('input[name="mode"]');
  var dr=document.getElementById('dr');
  var mCards=document.querySelectorAll('.mode-card');
  var dBtns=document.querySelectorAll('.diff-btn');
  var dInputs=document.querySelectorAll('.diff-btn input');
  modes.forEach(function(m,i){
    m.addEventListener('change',function(){
      dr.style.display=m.value==='ai'?'flex':'none';
      mCards.forEach(function(c){c.classList.remove('selected');});
      mCards[i].classList.add('selected');
    });
  });
  dInputs.forEach(function(d,i){
    d.addEventListener('change',function(){
      dBtns.forEach(function(b){b.classList.remove('active');});
      dBtns[i].classList.add('active');
    });
  });
})();
</script>

<?php else: ?>
<!-- ══════════════════  GAME  ══════════════════ -->
<div class="game-wrapper">
  <header>
    <h1>♟ <span>Chess</span></h1>
    <div class="mode-badge"><?= htmlspecialchars($modeLabel) ?></div>
  </header>

  <div class="game-layout">
    <div class="board-section">

      <!-- Black player bar -->
      <div class="player-bar <?= ($turn==='b'&&in_array($status,['playing','check']))?'active-player':'' ?>">
        <div class="player-color black"></div>
        <span class="player-name"><?= ($mode==='ai'&&$playerColor==='w')?'🤖 Computer':'Black' ?></span>
        <span class="captured-pieces"><?= capturedStr($captured['b']) ?></span>
        <?php if($mode==='ai'&&$turn==='b'&&!$isHumanTurn&&in_array($status,['playing','check'])): ?>
          <span class="ai-thinking">thinking…</span>
        <?php endif; ?>
      </div>

      <div class="board-container">
        <div class="rank-labels">
          <?php for($r=0;$r<8;$r++): ?><span><?= 8-$r ?></span><?php endfor; ?>
        </div>
        <div>
          <div class="chess-board" id="board">
            <?php for($r=0;$r<8;$r++): for($c=0;$c<8;$c++):
              $isLight=($r+$c)%2===0; $piece=$board[$r][$c];
              $isSel=$selected&&$selected[0]===$r&&$selected[1]===$c;
              $isLgl=isset($legalSet[$r.','.$c]);
              $isLF=$lastFrom&&$lastFrom[0]===$r&&$lastFrom[1]===$c;
              $isLT=$lastTo&&$lastTo[0]===$r&&$lastTo[1]===$c;
              $isChk=$checkSquare&&$checkSquare[0]===$r&&$checkSquare[1]===$c;
              $hasPiece=$piece!=='';
              $cls=['square',$isLight?'light':'dark'];
              if($isSel) $cls[]='selected';
              if($isLgl) $cls[]='legal-move';
              if($isLgl&&$hasPiece) $cls[]='has-piece';
              if(($isLF||$isLT)&&!$isSel) $cls[]='last-move';
              if($isChk) $cls[]='in-check';
              $canClick=in_array($status,['playing','check'])&&$isHumanTurn;
            ?>
              <form method="post" style="display:contents">
                <input type="hidden" name="action" value="click">
                <input type="hidden" name="r" value="<?= $r ?>">
                <input type="hidden" name="c" value="<?= $c ?>">
                <button type="submit" class="<?= implode(' ',$cls) ?>" <?= !$canClick?'disabled':'' ?>>
                  <?php if($hasPiece): ?><span class="piece"><?= $GLYPHS[$piece]??'' ?></span><?php endif; ?>
                  <?php if($r===7): ?><span class="coord-label file"><?= chr(ord('a')+$c) ?></span><?php endif; ?>
                  <?php if($c===0): ?><span class="coord-label rank"><?= 8-$r ?></span><?php endif; ?>
                </button>
              </form>
            <?php endfor; endfor; ?>
          </div>
          <div class="file-labels">
            <?php foreach(['a','b','c','d','e','f','g','h'] as $fl): ?><span><?= $fl ?></span><?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- White player bar -->
      <div class="player-bar <?= ($turn==='w'&&in_array($status,['playing','check']))?'active-player':'' ?>">
        <div class="player-color white"></div>
        <span class="player-name"><?= ($mode==='ai'&&$playerColor==='b')?'🤖 Computer':'White' ?></span>
        <span class="captured-pieces"><?= capturedStr($captured['w']) ?></span>
      </div>
    </div>

    <!-- Side Panel -->
    <div class="side-panel">
      <div class="panel-box">
        <h2>Status</h2>
        <p class="status-message <?= $statusCls ?>"><?= htmlspecialchars($statusMsg[$status]) ?></p>
      </div>
      <div class="panel-box">
        <h2>Controls</h2>
        <div class="btn-group">
          <form method="post"><input type="hidden" name="action" value="new_game"><button type="submit" class="btn-primary">⟳ New Game</button></form>
          <form method="post"><input type="hidden" name="action" value="change_mode"><button type="submit">⇐ Change Mode</button></form>
        </div>
      </div>
      <div class="panel-box">
        <h2>Moves</h2>
        <div class="move-history-list" id="history">
          <?php if(empty($moveRows)): ?>
            <p style="color:var(--text-muted);font-style:italic;font-size:.85rem">No moves yet</p>
          <?php else: foreach($moveRows as $row): ?>
            <div class="move-row">
              <span class="move-num"><?= $row['num'] ?>.</span>
              <span class="move-white"><?= htmlspecialchars($row['white']) ?></span>
              <span class="move-black"><?= htmlspecialchars($row['black']) ?></span>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Promotion -->
<?php if($promotion): ?>
<?php $pCol=pieceColor($board[$promotion[0]][$promotion[1]]); ?>
<div class="promotion-overlay"><div class="promotion-modal">
  <h3>Promote Pawn</h3>
  <div class="promotion-choices">
    <?php foreach(['Q','R','B','N'] as $pp): ?>
      <form method="post"><input type="hidden" name="action" value="promote"><input type="hidden" name="piece" value="<?= $pp ?>"><button type="submit"><?= $GLYPHS[$pCol.$pp] ?></button></form>
    <?php endforeach; ?>
  </div>
</div></div>
<?php endif; ?>

<!-- Game Over -->
<?php if(in_array($status,['checkmate','stalemate'])): ?>
<div class="game-over-overlay"><div class="game-over-modal">
  <?php if($status==='checkmate'): ?>
    <h2>Checkmate!</h2><p><?= $turn==='w'?'Black':'White' ?> wins the game.</p>
  <?php else: ?>
    <h2>Stalemate</h2><p>The game is a draw.</p>
  <?php endif; ?>
  <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:4px">
    <form method="post"><input type="hidden" name="action" value="new_game"><button type="submit" class="btn-primary">⟳ Rematch</button></form>
    <form method="post"><input type="hidden" name="action" value="change_mode"><button type="submit">⇐ Menu</button></form>
  </div>
</div></div>
<?php endif; ?>

<script>
  var h=document.getElementById('history');
  if(h) h.scrollTop=h.scrollHeight;
</script>
<?php endif; ?>

</body>
</html>