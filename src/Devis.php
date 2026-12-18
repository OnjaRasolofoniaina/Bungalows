<?php
declare(strict_types=1);

namespace Bungalows;

class Devis
{
    private \PDO $db;
    private array $saisie;
    private array $bungalow;

    public function __construct(\PDO $db, array $saisie)
    {
        $this->db = $db;
        $this->saisie = $saisie;

        $stmt = $this->db->prepare('SELECT * FROM bungalow WHERE id = :id');
        $stmt->execute([':id' => $this->saisie['id_bungalow']]);
        $this->bungalow = $stmt->fetch();
    }

    public function calculer(): array
    {
        $detail = [];
        $total = 0;
        $dateCourante = new \DateTime($this->saisie['arrivee']);
        $dateDepart = new \DateTime($this->saisie['depart']);

        while ($dateCourante < $dateDepart) {
            $prixNuit = (float)$this->bungalow['prix_base'];
            $saisonInfo = Validator::getSaisonInfo($dateCourante);

            // R6: Majoration Haute Saison
            if ($saisonInfo['haute_saison']) {
                $prixNuit *= 1.5; // +50%
            }

            // R6: Majoration Week-end (vendredi ou samedi)
            $jourSemaine = (int)$dateCourante->format('N'); // 5 pour Vendredi, 6 pour Samedi
            if ($jourSemaine === 5 || $jourSemaine === 6) {
                $prixNuit *= 1.25; // +25%
            }

            $detail[] = [
                'date' => $dateCourante->format('Y-m-d'),
                'prix' => round($prixNuit),
                'haute_saison' => $saisonInfo['haute_saison']
            ];

            $total += round($prixNuit);
            $dateCourante->modify('+1 day');
        }

        // R7: Format de sortie
        return [
            'lignes' => [
                ['Séjour pour ' . $this->saisie['adultes'] . ' adulte(s) et ' . $this->saisie['enfants'] . ' enfant(s)', '' ],
                ['Prix total du séjour', (int)$total],
            ],
            'detail' => array_map(fn($d) => [$d['date'], $d['prix']], $detail),
            'reservable' => true
        ];
    }
}