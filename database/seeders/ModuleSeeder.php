<?php

namespace Database\Seeders;

use App\Models\LearningModule;
use Illuminate\Database\Seeder;

class ModuleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->modules() as $data) {
            $lessons = $data['lessons'];
            $quiz = $data['quiz'];
            unset($data['lessons'], $data['quiz']);
            // Demo journey: three modules per age group take months 1–3 (URS FR-009).
            $data['sequence'] = (($data['number'] - 1) % 3) + 1;
            $data['week_notes'] = [
                1 => 'Class at the centre: hands-on activity introducing "'.$data['title'].'".',
                2 => 'Story with Mubin in the app, then the home mission.',
                3 => 'Live online class: discuss the story and try a warm-up quiz.',
                4 => 'Money Lab game and the end-of-module quiz.',
            ];
            $module = LearningModule::updateOrCreate(['number' => $data['number']], $data);
            $module->lessons()->delete();
            foreach ($lessons as $i => [$title, $body]) {
                $module->lessons()->create(['title' => $title, 'type' => 'story', 'body' => $body, 'sort' => $i, 'week' => 2, 'audience' => 'kid']);
            }
            $objectives = implode(' ', array_map(fn ($o) => '• '.$o, $data['objectives']));
            $module->lessons()->create(['week' => 1, 'audience' => 'teacher', 'type' => 'story', 'sort' => 100, 'title' => 'Week 1 class plan (sample)',
                'body' => "Objectives: {$objectives}\nWarm-up 15 min · hands-on activity 45 min · worksheet 20 min · share-back 10 min. Replace this with the real teacher guide PDF."]);
            if ($data['sequence'] === 1) {
                $module->lessons()->create(['week' => 2, 'audience' => 'kid', 'type' => 'interactive', 'sort' => 50, 'title' => 'Ali at the pasar malam (interactive)', 'story' => self::sampleStory()]);
            }
            $module->lessons()->create(['week' => 2, 'audience' => 'parent', 'type' => 'story', 'sort' => 101, 'title' => 'Tip for parents',
                'body' => "This month your child is learning \"{$data['title']}\". Ask them to tell you the story, then help with the home mission: {$data['mission']}"]);
            $module->questions()->delete();
            foreach ($quiz as $i => [$q, $options, $correct, $why]) {
                $module->questions()->create(['question' => $q, 'options' => $options, 'correct_index' => $correct, 'explanation' => $why, 'sort' => $i]);
            }
            // FR-015: the module's home action (the old "mission"), checked by a parent.
            $module->update(['home_actions' => [\App\Support\HomeAction::clean([
                'week' => 2, 'title' => 'Home mission', 'objective' => 'Practise this month\'s money idea at home.', 'instructions' => $data['mission'],
                'due_days' => 7, 'checklist' => ['Do the mission with a parent', 'Tell your parent what you learned'],
                'evidence' => $data['sequence'] === 1 ? 'photo_or_note' : 'note', 'verification' => $data['sequence'] === 1 ? 'parent_teacher' : 'parent', 'points' => 50,
            ])]]);
            // FR-012: version 1 is what children see now. Re-running the seeder starts a fresh history.
            $module->versions()->delete();
            $module->update(['status' => 'published', 'is_published' => true, 'published_version_id' => null]);
            app(\App\Services\ModuleVersionService::class)->baseline($module->fresh());
        }
    }

    private function modules(): array
    {
        return [
            [
                'number' => 1, 'slug' => 'what-is-money', 'title' => 'What is Money?', 'tier' => 'little', 'age_min' => 5, 'age_max' => 7,
                'emoji' => '🪙', 'color' => 'coin', 'bonus_points' => 100,
                'summary' => 'Meet ringgit and sen! Learn the coins and notes, count them, and find out why we use money.',
                'objectives' => ['Recognise RM coins and notes', 'Count money up to RM10', 'Know that money is swapped for things we need'],
                'game_key' => 'coin-sorter',
                'game_config' => [
                    'items' => [
                        ['label' => '10 sen', 'value' => 0.10, 'emoji' => '🪙'], ['label' => '20 sen', 'value' => 0.20, 'emoji' => '🪙'],
                        ['label' => '50 sen', 'value' => 0.50, 'emoji' => '🪙'], ['label' => 'RM1', 'value' => 1, 'emoji' => '💵'],
                        ['label' => 'RM5', 'value' => 5, 'emoji' => '💵'], ['label' => 'RM10', 'value' => 10, 'emoji' => '💵'],
                    ],
                    'shop' => [
                        ['item' => 'Ice cream', 'emoji' => '🍦', 'price' => 2, 'paid' => 5], ['item' => 'Pencil', 'emoji' => '✏️', 'price' => 1, 'paid' => 2],
                        ['item' => 'Storybook', 'emoji' => '📘', 'price' => 6, 'paid' => 10], ['item' => 'Apple', 'emoji' => '🍎', 'price' => 0.5, 'paid' => 1],
                    ],
                ],
                'mission' => 'Count the coins in your money box with a parent. How much do you have?',
                'lessons' => [
                    ['Long ago, people swapped things', "Before money, people traded. A fisherman swapped 🐟 fish for 🍚 rice. But what if the rice farmer didn't want fish? Money fixed that! Everyone agrees money has value, so we can swap it for anything."],
                    ['Ringgit and sen', "In Malaysia we use the Ringgit (RM). 100 sen make RM1. Coins are 10 sen, 20 sen and 50 sen. Notes are RM1, RM5, RM10, RM20, RM50 and RM100."],
                    ['Money is earned', "Money doesn't grow on trees 🌳. Grown-ups earn money by working. That's why we use it carefully!"],
                ],
                'quiz' => [
                    ['How many sen make RM1?', ['10 sen', '50 sen', '100 sen'], 2, '100 sen = RM1.'],
                    ['Which is worth more?', ['A 50 sen coin', 'A RM5 note', 'A 20 sen coin'], 1, 'RM5 is the same as 500 sen!'],
                    ['Where does money come from?', ['Trees', 'People earn it by working', 'It appears by magic'], 1, 'People earn money by working.'],
                ],
            ],
            [
                'number' => 2, 'slug' => 'needs-vs-wants', 'title' => 'Needs vs. Wants', 'tier' => 'little', 'age_min' => 5, 'age_max' => 10,
                'emoji' => '🤔', 'color' => 'sky2', 'bonus_points' => 100,
                'summary' => 'Some things we need to live. Others are nice to have. Learn to tell them apart!',
                'objectives' => ['Tell needs from wants', 'Explain why a thing is a need or a want', 'Pay for needs first'],
                'game_key' => 'swipe-it',
                'game_config' => ['items' => [
                    ['name' => 'Drinking water', 'emoji' => '💧', 'answer' => 'need', 'why' => 'We need water to live.'],
                    ['name' => 'Toy robot', 'emoji' => '🤖', 'answer' => 'want', 'why' => 'Fun, but we can live without it.'],
                    ['name' => 'School shoes', 'emoji' => '👟', 'answer' => 'need', 'why' => 'Needed to go to school.'],
                    ['name' => 'Candy', 'emoji' => '🍬', 'answer' => 'want', 'why' => 'A treat, not a need.'],
                    ['name' => 'Rice', 'emoji' => '🍚', 'answer' => 'need', 'why' => 'Food keeps us healthy.'],
                    ['name' => 'Video game', 'emoji' => '🎮', 'answer' => 'want', 'why' => 'Fun extra, not a need.'],
                    ['name' => 'Medicine when sick', 'emoji' => '💊', 'answer' => 'need', 'why' => 'Helps us get better.'],
                    ['name' => 'New sticker set', 'emoji' => '🌟', 'answer' => 'want', 'why' => 'Nice to have.'],
                    ['name' => 'A home', 'emoji' => '🏠', 'answer' => 'need', 'why' => 'Everyone needs shelter.'],
                    ['name' => 'Designer cap', 'emoji' => '🧢', 'answer' => 'want', 'why' => 'A normal cap or none works too.'],
                ]],
                'mission' => 'Walk around the kitchen and sort 5 things into needs and wants with your parent.',
                'lessons' => [
                    ['What is a need?', "A need is something we must have to live and be safe: food 🍚, water 💧, clothes 👕, a home 🏠, and medicine 💊."],
                    ['What is a want?', "A want is something nice to have, but we can live without it: toys 🧸, candy 🍭, games 🎮."],
                    ['Needs come first', "Smart kids pay for needs first. If there is money left, they can save some and use a little for wants."],
                ],
                'quiz' => [
                    ['Which one is a NEED?', ['Candy', 'Water', 'Toy car'], 1, 'We need water to live.'],
                    ['Which one is a WANT?', ['School shoes', 'Rice', 'Video game'], 2, 'Games are fun but not needed.'],
                    ['What should we pay for first?', ['Wants', 'Needs', 'Whatever is cheapest'], 1, 'Needs always come first.'],
                ],
            ],
            [
                'number' => 3, 'slug' => 'saving-and-waiting', 'title' => 'Saving & Waiting', 'tier' => 'little', 'age_min' => 5, 'age_max' => 10,
                'emoji' => '🌱', 'color' => 'berry', 'bonus_points' => 150,
                'summary' => 'Waiting can win you something bigger! Grow a money garden by saving instead of spending.',
                'objectives' => ['Understand that saving means waiting', 'See that waiting can bring a bigger reward', 'Start a saving habit'],
                'game_key' => 'piggy-garden',
                'game_config' => ['days' => 7, 'coins_per_day' => 1, 'grow_days' => 3, 'treat_cost' => 1],
                'mission' => 'Put one real coin into a jar every day for a week.',
                'lessons' => [
                    ['The marshmallow test', "Would you take 1 marshmallow now, or wait a little and get 2? Kids who wait get MORE. Saving money works the same way!"],
                    ['A money box is a seed', "Every coin you put in your money box is like a seed 🌱. If you keep it planted, it grows into something bigger 🌳."],
                    ['Save first', "When you get money, put some in your money box FIRST. Then decide what to do with the rest."],
                ],
                'quiz' => [
                    ['What does saving mean?', ['Spending everything now', 'Keeping money for later', 'Losing money'], 1, 'Saving means keeping money for later.'],
                    ['1 sticker now, or 3 stickers tomorrow?', ['1 now', '3 tomorrow', 'None'], 1, 'Waiting gets you more!'],
                    ['When should you save?', ['First, as soon as you get money', 'Only if money is left', 'Never'], 0, 'Pay yourself first!'],
                ],
            ],
            [
                'number' => 4, 'slug' => 'goals-and-budgeting', 'title' => 'Goals & Budgeting', 'tier' => 'smart', 'age_min' => 8, 'age_max' => 10,
                'emoji' => '🫙', 'color' => 'grape', 'bonus_points' => 200,
                'summary' => 'Split your money into Spend, Save and Share jars, and make a plan to reach a goal.',
                'objectives' => ['Set a savings goal with a price and date', 'Split money into Spend / Save / Share', 'Adjust a budget when surprises happen'],
                'game_key' => 'three-jars',
                'game_config' => [
                    'weeks' => 4, 'allowance' => 10, 'goal' => ['name' => 'Bicycle bell', 'emoji' => '🔔', 'price' => 12],
                    'events' => [
                        ['text' => "Your friend's birthday! A small gift costs RM3.", 'jar' => 'spend', 'amount' => 3],
                        ['text' => 'The school has a charity drive. Can you give RM1?', 'jar' => 'share', 'amount' => 1],
                        ['text' => 'You lost your eraser. A new one costs RM2.', 'jar' => 'spend', 'amount' => 2],
                        ['text' => 'Grandma gives you RM5! Where will it go?', 'jar' => 'gift', 'amount' => 5],
                    ],
                ],
                'mission' => 'Write your savings goal and its price on a card and stick it on the fridge.',
                'lessons' => [
                    ['Three jars', "Smart savers use 3 jars: 🛍️ SPEND for small things now, 🏦 SAVE for goals, and 💝 SHARE to help others."],
                    ['A goal needs a plan', "Want a RM12 bicycle bell? If you save RM3 a week, you'll have it in 4 weeks! Goal ÷ weekly saving = number of weeks."],
                    ['Surprises happen', "Sometimes you need money for something unexpected. That's why we budget — and keep a little extra."],
                ],
                'quiz' => [
                    ['What are the three jars?', ['Spend, Save, Share', 'Toys, Candy, Games', 'Mum, Dad, Me'], 0, 'Spend, Save and Share!'],
                    ['Goal is RM20. You save RM5 a week. How many weeks?', ['2', '4', '10'], 1, 'RM20 ÷ RM5 = 4 weeks.'],
                    ['Why keep a little extra money?', ['For surprises', 'To show off', 'No reason'], 0, 'Surprise costs happen!'],
                ],
            ],
            [
                'number' => 5, 'slug' => 'earning-money', 'title' => 'Earning Money', 'tier' => 'smart', 'age_min' => 8, 'age_max' => 12,
                'emoji' => '🧁', 'color' => 'coin', 'bonus_points' => 200,
                'summary' => 'Run your own kuih stall! Learn about cost, price, profit and loss.',
                'objectives' => ['Know that money comes from work and value', 'Work out cost, price and profit', 'Change plans when things change'],
                'game_key' => 'kuih-stall',
                'game_config' => [
                    'days' => 5, 'start_cash' => 20, 'cost_per_kuih' => 0.5,
                    'weather' => [['type' => 'sunny', 'emoji' => '☀️', 'demand' => 30], ['type' => 'cloudy', 'emoji' => '⛅', 'demand' => 20], ['type' => 'rainy', 'emoji' => '🌧️', 'demand' => 8], ['type' => 'festival', 'emoji' => '🎉', 'demand' => 45], ['type' => 'sunny', 'emoji' => '☀️', 'demand' => 28]],
                ],
                'mission' => 'Do 3 chores your parent agrees on this week.',
                'lessons' => [
                    ['Earning means giving value', "People pay you when you give them something they want: a tasty kuih 🧁, a clean car 🚗, or help in the garden 🌻."],
                    ['Cost, price and profit', "COST is what you spend to make it. PRICE is what you sell it for. PROFIT = price − cost. If cost is more than price, that's a LOSS."],
                    ['Smart sellers plan', "On rainy days fewer people come. A smart seller makes fewer kuih so nothing is wasted."],
                ],
                'quiz' => [
                    ['A kuih costs 50 sen to make and sells for RM1. Profit?', ['50 sen', 'RM1', 'RM1.50'], 0, 'RM1 − 50 sen = 50 sen profit.'],
                    ['What is a loss?', ['When you earn more than you spend', 'When you spend more than you earn', 'A lost wallet'], 1, 'Spending more than you earn is a loss.'],
                    ['It will rain tomorrow. What should you do?', ['Make more kuih', 'Make fewer kuih', 'Raise the price a lot'], 1, 'Fewer customers means make fewer.'],
                ],
            ],
            [
                'number' => 6, 'slug' => 'smart-shopping', 'title' => 'Smart Shopping', 'tier' => 'smart', 'age_min' => 8, 'age_max' => 12,
                'emoji' => '🛒', 'color' => 'brand', 'bonus_points' => 200,
                'summary' => 'Beat the supermarket! Compare prices, find the best deal, and stay on budget.',
                'objectives' => ['Compare prices and price per unit', 'Spot fake "sale" tricks', 'Stay within a budget'],
                'game_key' => 'supermarket-dash',
                'game_config' => [
                    'budget' => 25,
                    'list' => [
                        ['item' => 'Milk', 'emoji' => '🥛', 'options' => [['name' => '1 litre', 'price' => 6.5, 'units' => 1], ['name' => '2 litres', 'price' => 11, 'units' => 2]]],
                        ['item' => 'Bread', 'emoji' => '🍞', 'options' => [['name' => 'Brand A, 400g', 'price' => 4.2, 'units' => 400], ['name' => 'Brand B, 600g', 'price' => 5.4, 'units' => 600]]],
                        ['item' => 'Apples', 'emoji' => '🍎', 'options' => [['name' => '4 apples', 'price' => 6, 'units' => 4], ['name' => '"SALE!" 3 apples', 'price' => 5.1, 'units' => 3]]],
                        ['item' => 'Eggs', 'emoji' => '🥚', 'options' => [['name' => '10 eggs', 'price' => 4.5, 'units' => 10], ['name' => '30 eggs', 'price' => 12, 'units' => 30]]],
                    ],
                ],
                'mission' => 'At a shop, compare the price of 2 brands of the same thing with a parent.',
                'lessons' => [
                    ['Bigger is not always cheaper', "To compare, find the price for ONE unit. 2 litres for RM11 is RM5.50 a litre — cheaper than RM6.50 for 1 litre!"],
                    ['Watch out for "SALE!"', "A big red SALE sign doesn't always mean a good deal. Do the maths: 3 apples for RM5.10 is RM1.70 each, but 4 for RM6 is only RM1.50 each."],
                    ['Stick to your list', "Make a list before you go. Shops put sweets near the cashier so you buy without thinking!"],
                ],
                'quiz' => [
                    ['Which is cheaper per litre: 1L for RM6.50 or 2L for RM11?', ['1L for RM6.50', '2L for RM11', 'Same'], 1, 'RM11 ÷ 2 = RM5.50 per litre.'],
                    ['A SALE sign always means...', ['The best deal', 'You must check the maths', 'It is free'], 1, 'Always check the price per unit.'],
                    ['Why make a shopping list?', ['To avoid impulse buys', 'To spend more', 'Shops require it'], 0, 'A list keeps you on budget.'],
                ],
            ],
            [
                'number' => 7, 'slug' => 'banks-and-interest', 'title' => 'Banks & Interest', 'tier' => 'young', 'age_min' => 10, 'age_max' => 13,
                'emoji' => '🏦', 'color' => 'sky2', 'bonus_points' => 250,
                'summary' => 'Why keep money in a bank? Meet interest — and the magic of compounding.',
                'objectives' => ['Know how banks keep money safe', 'Understand simple vs. compound interest', 'See why starting early matters'],
                'game_key' => 'money-tree',
                'game_config' => ['rate' => 5, 'deposit' => 100, 'max_years' => 20, 'challenges' => [
                    ['q' => 'Aina saves RM100 at age 10. Ben saves RM100 at age 20. Both keep it until 30. Who has more?', 'options' => ['Aina', 'Ben', 'Same'], 'answer' => 0],
                    ['q' => 'With compound interest, you earn interest on...', 'options' => ['Only your first deposit', 'Your deposit AND past interest', 'Nothing'], 'answer' => 1],
                    ['q' => 'Which grows faster over 20 years?', 'options' => ['Simple interest', 'Compound interest'], 'answer' => 1],
                ]],
                'mission' => 'Look at a bank savings book or banking app statement with a parent.',
                'lessons' => [
                    ['Banks keep money safe', "A bank keeps your money safe 🔐 and protected. In Malaysia, deposits are protected by PIDM up to a limit."],
                    ['Interest: the bank pays you', "When you save in a bank, the bank pays you a little extra called INTEREST. 5% interest on RM100 = RM5 a year."],
                    ['Compound interest', "Next year you earn interest on RM105, not just RM100! Interest on interest is called COMPOUNDING — the longer you wait, the faster it grows 📈."],
                ],
                'quiz' => [
                    ['5% interest on RM200 for one year is...', ['RM5', 'RM10', 'RM20'], 1, '5% of 200 = 10.'],
                    ['Compound interest means...', ['Interest on interest', 'No interest', 'Paying the bank'], 0, 'You earn on your interest too.'],
                    ['Why start saving early?', ['Compounding has more time to work', 'Banks only accept kids', 'No reason'], 0, 'Time makes compounding powerful.'],
                ],
            ],
            [
                'number' => 8, 'slug' => 'intro-to-investing', 'title' => 'Intro to Investing', 'tier' => 'young', 'age_min' => 11, 'age_max' => 13,
                'emoji' => '🏝️', 'color' => 'brand', 'bonus_points' => 300,
                'summary' => 'Become an Island Investor! Learn risk, return, and why you never put all your eggs in one basket.',
                'objectives' => ['Understand risk vs. return', 'Learn to diversify', 'Know gold and unit trusts are types of investment', 'Think long-term'],
                'game_key' => 'island-investor',
                'game_config' => [
                    'start' => 100, 'rounds' => 5,
                    'assets' => [
                        ['key' => 'vault', 'name' => 'Safe Vault', 'emoji' => '🏦', 'risk' => 'Low'],
                        ['key' => 'gold', 'name' => 'Gold Mine', 'emoji' => '🪙', 'risk' => 'Medium'],
                        ['key' => 'farm', 'name' => 'Fruit Farm', 'emoji' => '🍍', 'risk' => 'Medium'],
                        ['key' => 'treasure', 'name' => 'Treasure Expedition', 'emoji' => '🏴‍☠️', 'risk' => 'High'],
                    ],
                    'events' => [
                        ['text' => '☀️ Perfect weather! Fruit sells well.', 'returns' => ['vault' => 2, 'gold' => 1, 'farm' => 15, 'treasure' => -20]],
                        ['text' => '🌊 A storm sinks the expedition ship!', 'returns' => ['vault' => 2, 'gold' => 5, 'farm' => -5, 'treasure' => -60]],
                        ['text' => '💎 The expedition finds treasure!', 'returns' => ['vault' => 2, 'gold' => -3, 'farm' => 4, 'treasure' => 90]],
                        ['text' => '🐛 Bugs attack the farm.', 'returns' => ['vault' => 2, 'gold' => 6, 'farm' => -25, 'treasure' => 10]],
                        ['text' => '📈 Calm year. Everything grows a little.', 'returns' => ['vault' => 2, 'gold' => 4, 'farm' => 8, 'treasure' => 5]],
                    ],
                ],
                'mission' => 'Ask a parent about one long-term saving or investment your family has (no amounts needed).',
                'lessons' => [
                    ['Saving vs. investing', "Saving keeps money safe. INVESTING puts money to work so it can grow more — but it can also go down."],
                    ['Risk and return', "Higher possible reward usually means higher risk. A treasure hunt 🏴‍☠️ could win big… or lose everything."],
                    ['Don\'t put all your eggs in one basket 🧺', "Spread your money across different things. Gold 🪙, unit trusts and savings are different baskets. If one drops, the others can hold you up."],
                ],
                'quiz' => [
                    ['What does diversify mean?', ['Put all money in one thing', 'Spread money across different things', 'Spend it all'], 1, 'Spreading money lowers risk.'],
                    ['High possible return usually means...', ['High risk', 'No risk', 'Guaranteed money'], 0, 'Bigger rewards come with bigger risks.'],
                    ['Investing is best for...', ['Money you need tomorrow', 'Long-term goals', 'Buying candy'], 1, 'Investments need time.'],
                ],
            ],
            [
                'number' => 9, 'slug' => 'money-safety-and-values', 'title' => 'Money Safety & Values', 'tier' => 'young', 'age_min' => 8, 'age_max' => 13,
                'emoji' => '🕵️', 'color' => 'berry', 'bonus_points' => 200,
                'summary' => 'Become a Scam Detective, protect your information, and discover the joy of sharing.',
                'objectives' => ['Recognise common scams', 'Keep personal information private', 'Understand giving and sharing'],
                'game_key' => 'scam-detective',
                'game_config' => ['messages' => [
                    ['from' => 'Unknown number', 'text' => 'Congratulations!! You WON a free iPhone 📱 Click this link and enter your mum\'s bank password to claim!', 'scam' => true, 'why' => 'No real prize asks for a bank password.'],
                    ['from' => 'Teacher Aisyah', 'text' => 'Reminder: bring your art box to class tomorrow.', 'scam' => false, 'why' => 'A normal message from someone you know.'],
                    ['from' => 'GameRewardz', 'text' => 'Get 10,000 free gems! Just send us your parent\'s card number 💳', 'scam' => true, 'why' => 'Never share card numbers for "free" stuff.'],
                    ['from' => 'Bank (fake)', 'text' => 'Your account is locked! Reply with your PIN within 5 minutes or lose all money!!!', 'scam' => true, 'why' => 'Banks never ask for your PIN. Rushing you is a trick.'],
                    ['from' => 'Dad', 'text' => 'Pick you up at 5pm after football 👍', 'scam' => false, 'why' => 'A normal message from family.'],
                    ['from' => 'Stranger online', 'text' => 'Hi! What is your home address and school? I want to send you a gift 🎁', 'scam' => true, 'why' => 'Never share your address or school with strangers.'],
                ]],
                'mission' => 'Agree on one family rule for staying safe online.',
                'lessons' => [
                    ['What is a scam?', "A scam is a trick to steal your money or information. Scammers promise prizes 🎁, make you rush ⏰, or pretend to be someone you trust."],
                    ['Keep it private', "NEVER share passwords, PINs, card numbers, your address or your school online. If something feels wrong, tell a parent."],
                    ['The joy of sharing', "Money can also help others. Giving to people in need 💝 makes our community stronger — and feels great!"],
                ],
                'quiz' => [
                    ['A message says you won a prize and asks for a password. It is...', ['A scam', 'Real', 'A gift from school'], 0, 'Real prizes never ask for passwords.'],
                    ['Who should you tell if something feels wrong online?', ['Nobody', 'A parent or trusted adult', 'The stranger'], 1, 'Always tell a trusted adult.'],
                    ['Which is safe to share with a stranger online?', ['Your PIN', 'Your home address', 'None of these'], 2, 'Keep personal info private.'],
                ],
            ],
        ];
    }

    /** Demo interactive story (URS FR-013): narration, two questions, a branch and two endings. */
    public static function sampleStory(): array
    {
        return [
            'characters' => [['id' => 'mubin', 'name' => 'Mubin', 'emoji' => '🐷'], ['id' => 'ali', 'name' => 'Ali', 'emoji' => '👦'], ['id' => 'makcik', 'name' => 'Mak Cik Siti', 'emoji' => '👵']],
            'start' => 's1',
            'scenes' => [
                ['id' => 's1', 'kind' => 'narration', 'character' => 'mubin', 'background' => '🏮', 'title' => 'Saturday night', 'text' => 'It\'s Saturday night at the pasar malam! Ali has RM5 from his Duit Raya.', 'next' => 's2'],
                ['id' => 's2', 'kind' => 'narration', 'character' => 'ali', 'background' => '🍢', 'text' => 'Wow, so many snacks! I want everything!', 'next' => 'q1'],
                ['id' => 'q1', 'kind' => 'question', 'character' => 'mubin', 'text' => 'Ali buys apple juice for RM2 and a kuih for RM1. How much does he have left from RM5?', 'next' => 'c1',
                    'options' => [['text' => 'RM2', 'correct' => true, 'feedback' => 'Yes! 5 − 2 − 1 = 2.'], ['text' => 'RM3', 'correct' => false, 'feedback' => 'Remember to take away both things.'], ['text' => 'RM1', 'correct' => false, 'feedback' => 'Count again: 5 − 2 − 1.']]],
                ['id' => 'c1', 'kind' => 'choice', 'character' => 'mubin', 'background' => '🚗', 'text' => 'Ali sees a toy car for RM2. What should he do with his last RM2?',
                    'choices' => [['text' => 'Buy the toy car now', 'feedback' => 'Fun today, but nothing left for later…', 'next' => 'end_spend'], ['text' => 'Save it in his tabung', 'feedback' => 'Great saving! 🐷', 'next' => 's3']]],
                ['id' => 's3', 'kind' => 'narration', 'character' => 'makcik', 'background' => '🏺', 'text' => 'Clever boy! If you save again next week, you\'ll have RM4.', 'next' => 'q2'],
                ['id' => 'q2', 'kind' => 'question', 'character' => 'mubin', 'text' => 'If Ali saves RM2 every week, how much will he have after 3 weeks?', 'next' => 'end_good',
                    'options' => [['text' => 'RM6', 'correct' => true, 'feedback' => 'Correct! 2 + 2 + 2 = 6.'], ['text' => 'RM5', 'correct' => false, 'feedback' => 'Add RM2 three times.'], ['text' => 'RM8', 'correct' => false, 'feedback' => 'That\'s 4 weeks. Try 3.']]],
                ['id' => 'end_good', 'kind' => 'end', 'outcome' => 'good', 'title' => 'Super Saver!', 'text' => 'Ali\'s tabung is growing. Saving a little every week adds up!'],
                ['id' => 'end_spend', 'kind' => 'end', 'outcome' => 'retry', 'title' => 'All spent', 'text' => 'The toy was fun, but Ali has nothing left for later. Play again and try saving!'],
            ],
        ];
    }
}
