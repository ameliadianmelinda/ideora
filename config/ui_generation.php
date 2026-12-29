<?php

/*
|--------------------------------------------------------------------------
| UI prototype generation
|--------------------------------------------------------------------------
|
| Options the AI may choose from when it sets the design direction of a project
| (see resources/prompts/ui/plan.md), plus the verified photo library. The shared
| design standards themselves live in resources/prompts/ui/standards.md and are
| sent with every screen request by App\Services\UiDesignSystem.
|
*/

return [

    'max_screens' => 5,

    // Screens a project can have after adding some through the chat
    'max_screens_total' => 8,

    // Tailwind palette names the AI may use as the primary color
    'palettes' => ['indigo', 'violet', 'purple', 'blue', 'sky', 'cyan', 'teal', 'emerald', 'green', 'lime', 'amber', 'orange', 'rose', 'red', 'pink'],

    // Colour and font names people type in the chat. A request with only these (and filler words) is applied
    // right away without the AI, see ProjectStudio::plainLookRequest. Longer names first.
    'chat_colors' => [
        'biru muda' => 'sky', 'biru langit' => 'sky', 'merah muda' => 'pink', 'merah jambu' => 'pink', 'hijau toska' => 'teal', 'hijau tosca' => 'teal',
        'hijau' => 'green', 'green' => 'green', 'biru' => 'blue', 'blue' => 'blue', 'pink' => 'pink', 'merah' => 'red', 'red' => 'red',
        'ungu' => 'violet', 'purple' => 'purple', 'violet' => 'violet', 'oranye' => 'orange', 'orange' => 'orange', 'oren' => 'orange', 'jingga' => 'orange',
        'kuning' => 'amber', 'toska' => 'teal', 'tosca' => 'teal', 'teal' => 'teal', 'nila' => 'indigo', 'indigo' => 'indigo', 'cyan' => 'cyan',
    ],
    'chat_fonts' => [
        'plus jakarta sans' => 'modern', 'plus jakarta' => 'modern', 'poppins' => 'poppins', 'poppin' => 'poppins', 'outfit' => 'geometric', 'nunito' => 'friendly', 'inter' => 'technical',
    ],

    // Neutral scales: warm (stone), cool (slate), pure (zinc/neutral/gray)
    'neutrals' => ['slate', 'gray', 'zinc', 'neutral', 'stone'],

    // Font pairings. `fonts` is the Bunny Fonts family list; `display` is used through the font-display class.
    'typography' => [
        'modern' => [
            'sans' => 'Plus Jakarta Sans',
            'display' => 'Plus Jakarta Sans',
            'fonts' => 'plus-jakarta-sans:400,500,600,700,800',
            'fits' => 'general SaaS, e-commerce, marketplaces, productivity',
            'guide' => 'font-display is the same sans: page titles font-semibold tracking-tight.',
        ],
        'editorial' => [
            'sans' => 'Plus Jakarta Sans',
            'display' => 'Instrument Serif',
            'fonts' => 'plus-jakarta-sans:400,500,600,700|instrument-serif:400,400i',
            'fits' => 'food & beverage, travel, hospitality, lifestyle, premium consumer',
            'guide' => 'font-display is an elegant serif (regular weight only): use it for the hero/page headline (large, leading-[1.05]), optionally with 1-3 key words in the primary color. Everything else in the sans.',
        ],
        'poppins' => [
            'sans' => 'Poppins',
            'display' => 'Poppins',
            'fonts' => 'poppins:400,500,600,700,800',
            'fits' => 'youthful consumer apps, food delivery, small business, campus',
            'guide' => 'font-display is the same round geometric sans: titles font-semibold tracking-tight.',
        ],
        'geometric' => [
            'sans' => 'Outfit',
            'display' => 'Outfit',
            'fonts' => 'outfit:400,500,600,700',
            'fits' => 'fintech, startups, mobility, logistics, booking',
            'guide' => 'font-display is the same geometric sans: titles font-semibold tracking-tight, large confident numbers.',
        ],
        'friendly' => [
            'sans' => 'Nunito',
            'display' => 'Nunito',
            'fonts' => 'nunito:400,600,700,800',
            'fits' => 'education, kids, health & wellness, community, non-profit',
            'guide' => 'font-display is the same rounded sans: titles font-bold, warm and approachable.',
        ],
        'technical' => [
            'sans' => 'Inter',
            'display' => 'Inter',
            'mono' => 'JetBrains Mono',
            'fonts' => 'inter:400,500,600,700|jetbrains-mono:400,500',
            'fits' => 'admin panels, analytics dashboards, developer tools, B2B operations',
            'guide' => 'font-display is the same sans: compact titles font-semibold tracking-tight; use font-mono for IDs, codes and numeric columns.',
        ],
        'humanist' => [
            'sans' => 'DM Sans',
            'display' => 'Fraunces',
            'fonts' => 'dm-sans:400,500,600,700|fraunces:400,500,600',
            'fits' => 'content, publishing, culture, events, personal brands',
            'guide' => 'font-display is a soft serif: use it for the page headline and section heroes (font-medium), body in the sans.',
        ],
    ],

    // Shape scale: outer cards, inner elements (images, tiles), controls (buttons, inputs, chips)
    'radius' => [
        'soft' => ['card' => 'rounded-3xl', 'inner' => 'rounded-2xl', 'control' => 'rounded-full', 'fits' => 'friendly consumer apps'],
        'balanced' => ['card' => 'rounded-2xl', 'inner' => 'rounded-xl', 'control' => 'rounded-xl', 'fits' => 'most products'],
        'crisp' => ['card' => 'rounded-xl', 'inner' => 'rounded-lg', 'control' => 'rounded-lg', 'fits' => 'professional, data-dense tools'],
    ],

    /*
    | Style presets the user can pick before generating ("auto" lets the AI decide). A preset fixes
    | these parts of the direction; the AI still chooses the rest (imagery, mood details) from the PRD.
    */
    'styles' => [
        'calm' => [
            'label' => 'Tenang & bersih',
            'hint' => 'Lapang, lembut, mudah dibaca',
            'mood' => 'calm, clean, airy, trustworthy',
            'direction' => ['neutral' => 'slate', 'typography' => 'modern', 'radius' => 'balanced', 'surface' => 'neutral', 'density' => 'comfortable'],
        ],
        'warm' => [
            'label' => 'Hangat & ramah',
            'hint' => 'Sudut membulat, terasa akrab',
            'mood' => 'warm, friendly, approachable',
            'direction' => ['neutral' => 'stone', 'typography' => 'friendly', 'radius' => 'soft', 'surface' => 'tinted', 'density' => 'comfortable'],
        ],
        'bold' => [
            'label' => 'Berani & energik',
            'hint' => 'Kontras tegas, angka besar',
            'mood' => 'bold, energetic, confident',
            'direction' => ['neutral' => 'zinc', 'typography' => 'geometric', 'radius' => 'balanced', 'surface' => 'white', 'density' => 'comfortable'],
        ],
        'elegant' => [
            'label' => 'Elegan & premium',
            'hint' => 'Judul serif, mewah, berkelas',
            'mood' => 'elegant, premium, refined',
            'direction' => ['neutral' => 'stone', 'typography' => 'editorial', 'radius' => 'soft', 'surface' => 'white', 'density' => 'comfortable'],
        ],
        'professional' => [
            'label' => 'Profesional & data',
            'hint' => 'Rapi dan padat, cocok untuk dashboard',
            'mood' => 'professional, precise, efficient',
            'direction' => ['neutral' => 'slate', 'typography' => 'technical', 'radius' => 'crisp', 'surface' => 'neutral', 'density' => 'compact'],
        ],
    ],

    // Primary colors the user can pick (hex only for the swatches in the picker)
    'colors' => [
        'indigo' => '#4f46e5',
        'violet' => '#7c3aed',
        'blue' => '#2563eb',
        'teal' => '#0d9488',
        'emerald' => '#059669',
        'amber' => '#d97706',
        'orange' => '#ea580c',
        'rose' => '#e11d48',
    ],

    'surfaces' => ['tinted', 'neutral', 'white'],

    'densities' => ['comfortable', 'compact'],

    'imagery' => ['photography', 'iconography', 'data'],

    // Used when the AI returns nothing usable, and for projects generated before directions existed
    'default_direction' => [
        'primary' => 'indigo',
        'neutral' => 'slate',
        'typography' => 'modern',
        'radius' => 'balanced',
        'surface' => 'neutral',
        'density' => 'comfortable',
        'imagery' => 'iconography',
        'mood' => 'clean, trustworthy, modern',
    ],
    'legacy_direction' => [
        'typography' => 'editorial',
        'radius' => 'soft',
        'surface' => 'tinted',
        'imagery' => 'photography',
    ],

    /*
    | Verified Unsplash photos by subject (images.unsplash.com/photo-{id}). The AI only gets these
    | IDs; any other Unsplash ID in its output is replaced so a screen never shows a broken image.
    */
    'photos' => [
        'fried chicken' => ['1626082927389-6cd097cdc6ec', '1562967914-608f82629710'],
        'fried rice' => ['1512058564366-18510be2db19'],
        'satay / grill' => ['1555939594-58d7cb561ad1'],
        'noodles / ramen' => ['1569718212165-3a8278d5f624'],
        'dim sum' => ['1563245372-f21724e3856d'],
        'curry / soup' => ['1559847844-5315695dadae'],
        'burger' => ['1571091718767-18b5b1457add', '1568901346375-23c9450c58cd', '1550547660-d9450f859349'],
        'pizza' => ['1565299624946-b28f40a0ae38', '1513104890138-7c749659a591'],
        'salad / healthy bowl' => ['1546069901-ba9599a7e63c', '1512621776951-a57141f2eefd', '1490645935967-10de6ba17061'],
        'steak / meat' => ['1600891964092-4316c288032e', '1544025162-d76694265947'],
        'breakfast / toast / eggs' => ['1525351484163-7529414344d8', '1482049016688-2d3e1b311543', '1567620905732-2d1ec7ab7445'],
        'assorted dishes' => ['1504674900247-0877df9cc836', '1504754524776-8f4f37790ca0'],
        'cake / dessert' => ['1565958011703-44f9829ba187', '1551024601-bec78aea704b'],
        'coffee / drinks' => ['1495474472287-4d71bcdd2085', '1509042239860-f550ce710b93', '1461023058943-07fcbe16d735', '1572490122747-3968b75cc699', '1497515114629-f71d768fd07c', '1442512595331-e89e73853f31'],
        'restaurant / cafe / canteen' => ['1517248135467-4c7edcad34c4', '1555396273-367ea4eb4db5', '1521017432531-fbd92d768814', '1554118811-1e0d58224f24'],
        'kitchen / chef' => ['1556909114-f6e7ad7d3136'],
        'groceries / market' => ['1542838132-92c53300491e'],
        'shop / cashier' => ['1556742049-0cfed4f6a45d'],
        'online payment' => ['1563013544-824ae1b704d3'],
        'finance / documents' => ['1554224155-6726b3ff858f'],
        'office / team' => ['1522071820081-009f0129c71c', '1517245386807-bb43f82c33c4', '1519389950473-47ba0277781c', '1497366216548-37526070297c'],
        'technology / laptop / charts' => ['1460925895917-afdab827c52f', '1551288049-bebda4e38f71', '1498050108023-c5249f4df085', '1488590528505-98d2b5aba04b'],
        'electronics products' => ['1523275335684-37898b6baf30', '1505740420928-5e560c06d30e', '1526170375885-4d8ecf77b99f'],
        'education / books' => ['1503676260728-1c00da094a0b', '1427504494785-3a9ca7044f45'],
        'health / medical' => ['1576091160399-112ba8d25d1d', '1505751172876-fa1923c5c528'],
        'travel / nature' => ['1507525428034-b723cf961d3e', '1469854523086-cc02fe5d8800'],
        'property / house' => ['1560518883-ce09059eeffa', '1568605114967-8130f3a36994'],
        'fitness / gym' => ['1517836357463-d25dfeac3438'],
        'fashion / clothing' => ['1445205170230-053b83016050'],
        'industry / warehouse' => ['1581091226825-a6a2a5aee158', '1586528116311-ad8dd3c8310d'],
        'avatar woman' => ['1494790108377-be9c29b29330', '1438761681033-6461ffad8d80', '1544005313-94ddf0286df2', '1534528741775-53994a69daeb', '1580489944761-15a19d654956', '1607746882042-944635dfe10e'],
        'avatar man' => ['1507003211169-0a1dd7228f2d', '1500648767791-00dcc994a43e', '1472099645785-5658abf4ff4e', '1506794778202-cad84cf45f1d', '1599566150163-29194dcaad36', '1633332755192-727a05c4013d', '1527980965255-d3b416303d12'],
    ],

];
