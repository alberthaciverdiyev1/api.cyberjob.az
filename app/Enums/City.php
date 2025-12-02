<?php

namespace App\Enums;

enum City: string
{
    case BAKU = 'Baku';
    case GANJA = 'Ganja';
    case SUMQAYIT = 'Sumgayit';
    case MINGACEVIR = 'Mingachevir';
    case LENKARAN = 'Lankaran';
    case SHAKI = 'Shaki';
    case SHIRVAN = 'Shirvan';
    case NAFTALAN = 'Naftalan';
    case YEVLAX = 'Yevlakh';
    case KHANKENDI = 'Khankendi';
    case NAKHCHIVAN = 'Nakhchivan';

    case KHIRDALAN = 'Khirdalan';
    case AGDAM = 'Agdam';
    case AGDASH = 'Agdash';
    case AGCABEDI = 'Agjabadi';
    case AGSU = 'Agsu';
    case ASTARA = 'Astara';
    case BABEK = 'Babek';
    case BALAKAN = 'Balakan';
    case BEYLAGAN = 'Beylagan';
    case BILASUVAR = 'Bilasuvar';
    case DASHKESAN = 'Dashkasan';
    case FUZULI = 'Fuzuli';
    case GADABAY = 'Gadabay';
    case GOYCHAY = 'Goychay';
    case GOYGOL = 'Goygol';
    case HAJIGABUL = 'Hajigabul';
    case IMISHLI = 'Imishli';
    case ISMAYILLI = 'Ismayilli';
    case JALILABAD = 'Jalilabad';
    case KALBAJAR = 'Kalbajar';
    case KURDAMIR = 'Kurdamir';
    case LACHIN = 'Lachin';
    case LERIK = 'Lerik';
    case MASALLI = 'Masalli';
    case NEFTCHALA = 'Neftchala';
    case OGUZ = 'Oguz';
    case QABALA = 'Qabala';
    case QAX = 'Qakh';
    case QAZAKH = 'Gazakh';
    case QUBA = 'Quba';
    case QUBADLI = 'Qubadli';
    case QUSAR = 'Qusar';
    case SAATLI = 'Saatli';
    case SABIRABAD = 'Sabirabad';
    case SHABRAN = 'Shabran';
    case SHAMAKHI = 'Shamakhi';
    case SHAMKIR = 'Shamkir';
    case SIYAZAN = 'Siyazan';
    case TARTAR = 'Tartar';
    case TOVUZ = 'Tovuz';
    case UJAR = 'Ujar';
    case YARDIMLI = 'Yardimli';
    case ZAKATALA = 'Zagatala';
    case ZARDAB = 'Zardab';
    case ZANGILAN = 'Zangilan';

    case JULFA = 'Julfa';
    case ORDUBAD = 'Ordubad';
    case SHAHBUZ = 'Shahbuz';
    case SEDARAK = 'Sadarak';
    case SHARUR = 'Sharur';

    public static function list(): array
    {
        return [
            'Baku' => 'Bakı',
            'Ganja' => 'Gəncə',
            'Sumgayit' => 'Sumqayıt',
            'Mingachevir' => 'Mingəçevir',
            'Lankaran' => 'Lənkəran',
            'Shaki' => 'Şəki',
            'Shirvan' => 'Şirvan',
            'Naftalan' => 'Naftalan',
            'Yevlakh' => 'Yevlax',
            'Khankendi' => 'Xankəndi',
            'Nakhchivan' => 'Naxçıvan',

            'Khirdalan' => 'Xırdalan',
            'Agdam' => 'Ağdam',
            'Agdash' => 'Ağdaş',
            'Agcabadi' => 'Ağcabədi',
            'Agsu' => 'Ağsu',
            'Astara' => 'Astara',
            'Babek' => 'Babək',
            'Balakan' => 'Balakən',
            'Beylagan' => 'Beyləqan',
            'Bilasuvar' => 'Biləsuvar',
            'Dashkesan' => 'Daşkəsən',
            'Fuzuli' => 'Füzuli',
            'Gadabay' => 'Gədəbəy',
            'Goychay' => 'Göyçay',
            'Goygol' => 'Göygöl',
            'Hajigabul' => 'Hacıqabul',
            'Imishli' => 'İmişli',
            'Ismayilli' => 'İsmayıllı',
            'Jalilabad' => 'Cəlilabad',
            'Kalbajar' => 'Kəlbəcər',
            'Kurdamir' => 'Kürdəmir',
            'Lachin' => 'Laçın',
            'Lerik' => 'Lerik',
            'Masalli' => 'Masallı',
            'Neftchala' => 'Neftçala',
            'Oguz' => 'Oğuz',
            'Qabala' => 'Qəbələ',
            'Qax' => 'Qax',
            'Qazakh' => 'Qazax',
            'Quba' => 'Quba',
            'Qubadli' => 'Qubadlı',
            'Qusar' => 'Qusar',
            'Saatli' => 'Saatlı',
            'Sabirabad' => 'Sabirabad',
            'Shabran' => 'Şabran',
            'Shamakhi' => 'Şamaxı',
            'Shamkir' => 'Şəmkir',
            'Siyazan' => 'Siyəzən',
            'Tartar' => 'Tərtər',
            'Tovuz' => 'Tovuz',
            'Ujar' => 'Ucar',
            'Yardimli' => 'Yardımlı',
            'Zakatalа' => 'Zaqatala',
            'Zardab' => 'Zərdab',
            'Zangilan' => 'Zəngilan',

            'Julfa' => 'Culfa',
            'Ordubad' => 'Ordubad',
            'Shahbuz' => 'Şahbuz',
            'Sadarak' => 'Sədərək',
            'Sharur' => 'Şərur',
        ];
    }
    public static function search(string $input): ?self
    {
        $input = trim(mb_strtolower($input));

        $list = static::list();

        foreach ($list as $en => $az) {
            $enLower = mb_strtolower($en);
            $azLower = mb_strtolower($az);

            if ($input === $enLower || $input === $azLower) {
                return self::from($en);
            }
        }

        foreach ($list as $en => $az) {
            $enLower = mb_strtolower($en);
            $azLower = mb_strtolower($az);
            if (str_contains($enLower, $input) || str_contains($azLower, $input)) {
                return self::from($en);
            }
        }

        return null;
    }
}
