import CoinSorter from './CoinSorter';
import SwipeIt from './SwipeIt';
import PiggyGarden from './PiggyGarden';
import ThreeJars from './ThreeJars';
import KuihStall from './KuihStall';
import SupermarketDash from './SupermarketDash';
import MoneyTree from './MoneyTree';
import IslandInvestor from './IslandInvestor';
import ScamDetective from './ScamDetective';

/** game_key (stored on each module) → React game component. */
export const games = {
    'coin-sorter': CoinSorter,
    'swipe-it': SwipeIt,
    'piggy-garden': PiggyGarden,
    'three-jars': ThreeJars,
    'kuih-stall': KuihStall,
    'supermarket-dash': SupermarketDash,
    'money-tree': MoneyTree,
    'island-investor': IslandInvestor,
    'scam-detective': ScamDetective,
};
