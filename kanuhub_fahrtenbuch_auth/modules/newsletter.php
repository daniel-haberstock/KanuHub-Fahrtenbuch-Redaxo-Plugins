<div class="REX_VALUE[19] REX_VALUE[20]">
    <section class="section front-eventsx REX_VALUE[18]">
        <div class="container">
<?php
if($_GET["news"]=='') {
    echo "Hier findest du eine Übersicht der letzten Newsletter.\n";
    echo "<hr />\n";
    
    $sql = rex_sql::factory(1);
    $sql->setQuery("SELECT id, datum_versand, datum_erstellung, titel, header, zielgruppe, ersteller, reply_to FROM nl_mailing_archiv WHERE 1 ORDER BY datum_versand DESC");

    $sql->debugsql = 1; //Ausgabe Query

    $anzahl = $sql->getRows();
    for($i=0; $i<$sql->getRows(); $i++)
    {
        $nl_daten["$i"]["id"] = $sql->getValue('id');
        $nl_daten["$i"]["datum_versand"]=$sql->getValue('datum_versand');
        $nl_daten["$i"]["datum_erstellung"]=$sql->getValue('datum_erstellung');
        $nl_daten["$i"]["titel"]=$sql->getValue('titel');
        $nl_daten["$i"]["header"]=$sql->getValue('header');
        $nl_daten["$i"]["zielgruppe"]=$sql->getValue('zielgruppe');
        $nl_daten["$i"]["ersteller"]=$sql->getValue('ersteller');
        $nl_daten["$i"]["reply_to"]=$sql->getValue('reply_to');
        $sql->next();
    }
    ?>
    <table class="table table-striped">
        <thead>
            <tr>
                <th scope="col">Datum</th>
                <th scope="col">Betreff</th>
                <th scope="col">Bereich</th>
                <th scope="col">&nbsp;</th>
            </tr>
        </thead>
        <tbody>
            <?php
            foreach ($nl_daten as $value) {
                echo "<tr>\n";
                echo "<td scope=\"row\">".date("d.m.Y", strtotime($value["datum_versand"]))."</td>\n";
                echo "<td scope=\"row\">".$value["titel"]."</td>\n";
                echo "<td>".$value["zielgruppe"]."</td>\n";
                echo "<td><a href=\"".rex_geturl(88)."?news=".$value["id"]."\" target=\"_blank\"><i class=\"fa fa-eye\"></i></a></td>\n";
                echo "</tr>\n";
            }
            echo $efa_gesamt;
            ?>
        </tbody>
    </table>
    <?php
}
?>
        </div>
    </section>
</div>