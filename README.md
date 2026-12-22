# Safari Alpha

Jogo web para crianças de 4 a 7 anos aprenderem letras e sílabas. A criança percorre um mapa com quatro ambientes, joga uma fase para cada letra e ganha estrelas e moedas.

![Mapa do jogo com as fases da Fazendinha, da Floresta e da Savana](docs/mapa.png)

*Imagens feitas com os exploradores de exemplo do banco.*

## Os jogos

| Ambiente | Jogo | O que a criança faz |
|---|---|---|
| Fazendinha | Trilha da Formiguinha | Conhece as vogais |
| Floresta | Memória da Floresta | Encontra os pares de letra e animal |
| Savana | Ponte dos Crocodilos | Monta palavras com sílabas |
| Fundo do Mar | Resgate das Bolhas | Estoura as bolhas com a letra pedida |

![Ponte dos Crocodilos: a palavra MACACO montada com sílabas](docs/ponte.png)

## Outros recursos

- **Senha dos bichinhos:** a criança entra escolhendo três animais na ordem certa, sem precisar saber ler.
- **Progresso salvo:** estrelas, moedas e fases liberadas ficam no banco de dados.
- **Ranking** dos exploradores.
- **Administração:** editar e apagar exploradores ou zerar o progresso.

A senha dos bichinhos e a do administrador são conferidas no servidor, e cada criança só acessa o próprio progresso.

## Tecnologias

HTML, CSS, JavaScript, PHP e MySQL (ou MariaDB).

## Como rodar

Você precisa de PHP 7.4 ou mais novo, com a extensão `pdo_mysql`, e de MySQL ou MariaDB.

1. Baixe o projeto e entre na pasta do site:

   ```bash
   git clone https://github.com/Th1490sk8/safari-alpha.git
   cd safari-alpha/EduInfantil-main/EduInfantil-main
   ```

2. Crie o banco, com quatro exploradores de exemplo:

   ```bash
   mysql -u root -p --default-character-set=utf8mb4 < config/banco.sql
   ```

3. Ajuste `DB_USER` e `DB_PASS` em `config/Api.php`. Não publique a sua senha.
4. Inicie o servidor nessa mesma pasta. As páginas chamam `/view/api.php`, então ela precisa ser a raiz do site:

   ```bash
   php -S localhost:8080
   ```

5. Abra `http://localhost:8080/view/exploradores.html`, escolha a Ana e use a senha 🦁 🐘 🐒.

Para usar a administração (`/view/admin.html`), crie `config/admin.local.php` seguindo as instruções de [`admin.local.example.php`](EduInfantil-main/EduInfantil-main/config/admin.local.example.php).

## O que ainda é demonstração

- O login dos responsáveis, na primeira tela, ainda não confere e-mail nem senha.
- O Portal dos Pais e o Caderno de Exploração mostram dados de exemplo, sem ligação com o progresso da criança.

## Projeto relacionado

Este código tem a mesma base do repositório [IsabelaSQ/EduInfantil](https://github.com/IsabelaSQ/EduInfantil).
